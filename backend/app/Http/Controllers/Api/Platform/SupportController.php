<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Models\Rehab;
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

/** Support inbox for the platform owner: every rehab's tickets, reply, change status and priority. */
class SupportController extends Controller
{
    public function __construct(private SupportService $support, private AuditLogger $audit, private CurrentRehab $current, private FileStore $files) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = $this->tickets()->with(['raiser', 'rehab']);
        $status = $request->query('status', 'active');
        if ($status === 'active') {
            $q->whereIn('status', SupportTicket::ACTIVE);
        } elseif (array_key_exists($status, SupportTicket::STATUSES)) {
            $q->where('status', $status);
        }
        if ($rehabId = (int) $request->query('rehab_id')) {
            $q->where('rehab_id', $rehabId);
        }
        if (array_key_exists((string) $request->query('priority'), SupportTicket::PRIORITIES)) {
            $q->where('priority', $request->query('priority'));
        }
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('subject', 'like', '%' . addcslashes($term, '%_\\') . '%')->orWhere('ticket_code', $term));
        }
        $page = $q->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 WHEN 'low' THEN 4 ELSE 5 END")->orderByDesc('last_activity_at')->paginate($this->perPage());
        $reads = $this->support->readsFor($user, collect($page->items())->pluck('id')->all());

        return $this->paginated($page, fn ($t) => $this->support->presentTicket($t, $this->support->isUnread($t, $user, $reads[$t->id] ?? null), true));
    }

    /** Badge numbers: tickets with news for this owner, and counts per status. */
    public function summary(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $unread = $this->tickets()->where('last_reply_by_platform', false)->where('status', '!=', 'closed')
            ->whereNotExists(fn ($w) => $w->from('support_reads')
                ->whereColumn('support_reads.ticket_id', 'support_tickets.id')
                ->where('support_reads.user_id', $userId)
                ->whereColumn('support_reads.read_at', '>=', 'support_tickets.last_activity_at'))
            ->count();
        $byStatus = $this->tickets()->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        return $this->ok([
            'unread' => $unread,
            'by_status' => collect(SupportTicket::STATUSES)->map(fn ($l, $k) => (int) ($byStatus[$k] ?? 0)),
            'urgent_open' => $this->tickets()->whereIn('status', SupportTicket::ACTIVE)->where('priority', 'urgent')->count(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $ticket = $this->tickets()->with(['raiser', 'rehab'])->findOrFail($id);
        $rehab = Rehab::query()->findOrFail($ticket->rehab_id);
        $messages = $this->current->runAs($rehab, fn () => $ticket->messages()->with(['author', 'attachments'])->get());
        $this->support->markRead($ticket, $request->user());

        return $this->ok($this->support->presentTicket($ticket, false, true) + [
            'raised_by_email' => $ticket->raiser?->email,
            'raised_by_phone' => $ticket->raiser?->phone,
            'messages' => $messages->map(fn ($m) => $this->support->presentMessage($m, '/api/platform/support/attachments/'))->values(),
        ]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $ticket = $this->tickets()->findOrFail($id);
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'files' => ['nullable', 'array', 'max:' . SupportService::MAX_FILES],
            'files.*' => ['file', SupportService::FILE_RULE],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'files.max' => 'Attach up to ' . SupportService::MAX_FILES . ' files.',
            'files.*.mimes' => 'Attach screenshots (JPG, PNG, WEBP) or PDF only.',
            'files.*.max' => 'Each file must be 5 MB or smaller.',
        ]);
        $status = $data['status'] ?? 'waiting';
        $this->support->addMessage($ticket, $request->user(), trim($data['body']), $request->file('files', []), $data['idempotency_key'] ?? null, $status);
        $rehab = Rehab::query()->findOrFail($ticket->rehab_id);
        $this->audit->log('support_ticket_answered', 'Answered support ticket ' . $ticket->ticket_code . ' (' . $rehab->name . ')', $ticket, ['rehab_id' => $rehab->id, 'status' => $status]);
        $this->support->notifyRaiser($ticket->fresh(), $rehab, 'The support team replied. Status: ' . SupportTicket::STATUSES[$status] . '.');

        return $this->ok(null, 'Reply sent. The rehab has been notified.');
    }

    /** Change status or priority without writing a reply. */
    public function update(Request $request, int $id): JsonResponse
    {
        $ticket = $this->tickets()->findOrFail($id);
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(SupportTicket::STATUSES))],
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
        ]);
        $changes = [];
        if (! empty($data['priority']) && $data['priority'] !== $ticket->priority) {
            $changes['priority'] = $data['priority'];
        }
        if (! empty($data['status']) && $data['status'] !== $ticket->status) {
            $changes['status'] = $data['status'];
            $changes['resolved_at'] = in_array($data['status'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null;
            // A status change is news for the rehab: it shows as unread there.
            $changes['last_activity_at'] = now();
            $changes['last_reply_by_platform'] = true;
        }
        if (! $changes) {
            return $this->ok(null, 'Nothing changed.');
        }
        $before = $ticket->only(array_keys($changes));
        $ticket->forceFill($changes)->save();
        $this->support->markRead($ticket, $request->user());
        $rehab = Rehab::query()->findOrFail($ticket->rehab_id);
        $this->audit->log('support_ticket_updated', 'Updated support ticket ' . $ticket->ticket_code . ' (' . $rehab->name . ')', $ticket, [
            'rehab_id' => $rehab->id, 'before' => array_intersect_key($before, ['status' => 1, 'priority' => 1]), 'after' => array_intersect_key($changes, ['status' => 1, 'priority' => 1]),
        ]);
        if (isset($changes['status'])) {
            $this->support->notifyRaiser($ticket, $rehab, 'Status changed to: ' . SupportTicket::STATUSES[$changes['status']] . '.');
        }

        return $this->ok(null, 'Ticket updated.');
    }

    public function attachment(int $id): StreamedResponse
    {
        $a = SupportAttachment::query()->withoutGlobalScope('rehab')->findOrFail($id);
        $rehab = Rehab::query()->findOrFail($a->rehab_id);

        return $this->current->runAs($rehab, fn () => $this->files->response($a->stored_path, $a->original_name, $a->mime_type));
    }

    private function tickets()
    {
        return SupportTicket::query()->withoutGlobalScope('rehab');
    }
}
