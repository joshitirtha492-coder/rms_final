<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Services\AuditLogger;
use App\Services\FileStore;
use App\Services\SupportService;
use App\Support\CurrentRehab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Help center inside a rehab. Anyone signed in can raise a ticket. Staff see their own tickets;
 * the Rehab Admin sees every ticket of the rehab. Only the platform owner answers.
 */
class SupportController extends Controller
{
    public function __construct(private SupportService $support, private AuditLogger $audit, private CurrentRehab $current, private FileStore $files) {}

    public function options(): JsonResponse
    {
        return $this->ok([
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'statuses' => SupportTicket::STATUSES,
            'max_files' => SupportService::MAX_FILES,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = $this->visible($request)->with('raiser');
        $status = $request->query('status', 'all');
        if ($status === 'active') {
            $q->whereIn('status', ['open', 'in_progress', 'waiting']);
        } elseif (array_key_exists($status, SupportTicket::STATUSES)) {
            $q->where('status', $status);
        }
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('subject', 'like', '%' . addcslashes($term, '%_\\') . '%')->orWhere('ticket_code', $term));
        }
        $page = $q->orderByDesc('last_activity_at')->paginate($this->perPage());
        $reads = $this->support->readsFor($user, collect($page->items())->pluck('id')->all());

        return $this->paginated($page, fn ($t) => $this->support->presentTicket($t, $this->support->isUnread($t, $user, $reads[$t->id] ?? null)));
    }

    /** Count of tickets with a support reply the user has not opened yet (for the menu badge). */
    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->ok(['count' => $this->unreadCount($this->visible($request), $user->id, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'files' => ['nullable', 'array', 'max:' . SupportService::MAX_FILES],
            'files.*' => ['file', SupportService::FILE_RULE],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'files.max' => 'Attach up to ' . SupportService::MAX_FILES . ' files.',
            'files.*.mimes' => 'Attach screenshots (JPG, PNG, WEBP) or PDF only.',
            'files.*.max' => 'Each file must be 5 MB or smaller.',
        ]);
        $user = $request->user();
        $key = $data['idempotency_key'] ?? null;

        // Same form submitted twice (double click, retry after a timeout): return the first ticket.
        if ($key && ($existing = SupportTicket::query()->where('idempotency_key', $key)->first())) {
            return $this->ok(['id' => $existing->id, 'ticket_code' => $existing->ticket_code], 'Ticket ' . $existing->ticket_code . ' raised.');
        }

        $ticket = DB::transaction(function () use ($data, $user, $key) {
            $t = SupportTicket::query()->create([
                'user_id' => $user->id, 'subject' => trim($data['subject']), 'category' => $data['category'],
                'priority' => $data['priority'], 'status' => 'open', 'last_activity_at' => now(), 'idempotency_key' => $key,
            ]);
            $t->forceFill(['ticket_code' => 'TKT-' . str_pad((string) $t->id, 5, '0', STR_PAD_LEFT)])->save();

            return $t;
        });
        $this->support->addMessage($ticket, $user, trim($data['body']), $request->file('files', []), $key ? $key . ':first' : null);
        $this->audit->log('support_ticket_created', 'Raised support ticket ' . $ticket->ticket_code . ': ' . $ticket->subject, $ticket);
        $this->support->notifyPlatform($ticket->fresh(), $this->current->require(), true);

        return $this->created(['id' => $ticket->id, 'ticket_code' => $ticket->ticket_code], 'Ticket ' . $ticket->ticket_code . ' raised. The support team has been notified.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $ticket = $this->visible($request)->with(['raiser', 'messages.author', 'messages.attachments'])->findOrFail($id);
        $this->support->markRead($ticket, $request->user());

        return $this->ok($this->support->presentTicket($ticket, false) + [
            'messages' => $ticket->messages->map(fn ($m) => $this->support->presentMessage($m, '/api/support/attachments/'))->values(),
            'can_reply' => true,
            'can_close' => ! in_array($ticket->status, ['closed'], true),
        ]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $ticket = $this->visible($request)->findOrFail($id);
        if ($ticket->status === 'closed') {
            return $this->fail('This ticket is closed. Raise a new ticket if you still need help.');
        }
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'files' => ['nullable', 'array', 'max:' . SupportService::MAX_FILES],
            'files.*' => ['file', SupportService::FILE_RULE],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'files.max' => 'Attach up to ' . SupportService::MAX_FILES . ' files.',
            'files.*.mimes' => 'Attach screenshots (JPG, PNG, WEBP) or PDF only.',
            'files.*.max' => 'Each file must be 5 MB or smaller.',
        ]);
        $this->support->addMessage($ticket, $request->user(), trim($data['body']), $request->file('files', []), $data['idempotency_key'] ?? null);
        $this->audit->log('support_ticket_replied', 'Replied on support ticket ' . $ticket->ticket_code, $ticket);
        $this->support->notifyPlatform($ticket->fresh(), $this->current->require(), false);

        return $this->ok(null, 'Reply sent.');
    }

    /** The person who raised it (or the Rehab Admin) can close a ticket once the problem is solved. */
    public function close(Request $request, int $id): JsonResponse
    {
        $ticket = $this->visible($request)->findOrFail($id);
        if ($ticket->status !== 'closed') {
            $ticket->forceFill(['status' => 'closed', 'resolved_at' => $ticket->resolved_at ?? now()])->save();
            $this->audit->log('support_ticket_closed', 'Closed support ticket ' . $ticket->ticket_code, $ticket);
        }

        return $this->ok(null, 'Ticket closed.');
    }

    public function attachment(Request $request, int $id): StreamedResponse
    {
        $a = SupportAttachment::query()->findOrFail($id);
        $ticketId = DB::table('support_messages')->where('id', $a->message_id)->value('ticket_id');
        $this->visible($request)->findOrFail($ticketId);

        return $this->files->response($a->stored_path, $a->original_name, $a->mime_type);
    }

    /** Tickets this user may see (already limited to their rehab by the global scope). */
    private function visible(Request $request)
    {
        $user = $request->user();
        $q = SupportTicket::query();

        return $user->isRehabAdmin() ? $q : $q->where('user_id', $user->id);
    }

    private function unreadCount($query, int $userId, bool $platformSideActed): int
    {
        return $query->where('last_reply_by_platform', $platformSideActed)
            ->whereNotExists(fn ($w) => $w->from('support_reads')
                ->whereColumn('support_reads.ticket_id', 'support_tickets.id')
                ->where('support_reads.user_id', $userId)
                ->whereColumn('support_reads.read_at', '>=', 'support_tickets.last_activity_at'))
            ->count();
    }
}
