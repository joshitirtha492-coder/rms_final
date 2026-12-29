<?php

namespace App\Services;

use App\Mail\SimpleMail;
use App\Models\EmailLog;
use App\Models\Rehab;
use App\Models\SupportAttachment;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\CurrentRehab;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Shared help-center logic for the rehab side and the platform side.
 * Writes always run inside the ticket's own rehab context, so BelongsToRehab keeps every row in that rehab.
 * Emails carry only the ticket number and subject (never the message text, which may mention patients).
 */
class SupportService
{
    public const MAX_FILES = 3;
    public const FILE_RULE = 'mimes:jpg,jpeg,png,webp,pdf|max:5120';

    public function __construct(private CurrentRehab $current, private FileStore $files, private RehabMailer $mailer) {}

    /** Adds a message (with optional files) and updates the ticket. Returns the existing message on a repeated key. */
    public function addMessage(SupportTicket $ticket, User $author, string $body, array $files, ?string $key, ?string $newStatus = null): SupportMessage
    {
        $rehab = Rehab::query()->findOrFail($ticket->rehab_id);

        return $this->current->runAs($rehab, function () use ($ticket, $author, $body, $files, $key, $newStatus) {
            if ($key) {
                $existing = SupportMessage::query()->where('ticket_id', $ticket->id)->where('idempotency_key', $key)->first();
                if ($existing) {
                    return $existing;
                }
            }
            $stored = [];
            try {
                return DB::transaction(function () use ($ticket, $author, $body, $files, $key, $newStatus, &$stored) {
                    $platform = (bool) $author->is_platform_admin;
                    $message = SupportMessage::query()->create([
                        'ticket_id' => $ticket->id, 'user_id' => $author->id, 'is_platform' => $platform,
                        'body' => $body, 'idempotency_key' => $key,
                    ]);
                    foreach ($files as $file) {
                        /** @var UploadedFile $file */
                        $path = $this->files->put($file, 'support/' . $ticket->id);
                        $stored[] = $path;
                        SupportAttachment::query()->create([
                            'message_id' => $message->id,
                            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                            'stored_path' => $path,
                            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                            'size' => $file->getSize(),
                        ]);
                    }
                    $status = $newStatus ?? ($platform ? $ticket->status : (in_array($ticket->status, ['waiting', 'resolved', 'closed'], true) ? 'open' : $ticket->status));
                    $ticket->forceFill([
                        'status' => $status,
                        'last_activity_at' => now(),
                        'last_reply_by_platform' => $platform,
                        'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null,
                    ])->save();
                    $this->markRead($ticket, $author);

                    return $message;
                });
            } catch (\Throwable $e) {
                foreach ($stored as $p) {
                    $this->files->delete($p);
                }
                throw $e;
            }
        });
    }

    public function markRead(SupportTicket $ticket, User $user): void
    {
        DB::table('support_reads')->upsert(
            [['ticket_id' => $ticket->id, 'user_id' => $user->id, 'read_at' => now()]],
            ['ticket_id', 'user_id'], ['read_at'],
        );
    }

    /** read_at per ticket for one user: [ticket_id => Carbon]. */
    public function readsFor(User $user, array $ticketIds): array
    {
        if (! $ticketIds) {
            return [];
        }

        return DB::table('support_reads')->where('user_id', $user->id)->whereIn('ticket_id', $ticketIds)
            ->pluck('read_at', 'ticket_id')->map(fn ($v) => Carbon::parse($v))->all();
    }

    /** A ticket is unread for a user when the other side was the last to act after the user last opened it. */
    public function isUnread(SupportTicket $t, User $user, ?Carbon $readAt): bool
    {
        $otherSideActed = $user->is_platform_admin ? ! $t->last_reply_by_platform : $t->last_reply_by_platform;

        return $otherSideActed && ($readAt === null || $readAt->lt($t->last_activity_at));
    }

    public function presentTicket(SupportTicket $t, ?bool $unread = null, bool $withRehab = false): array
    {
        $row = [
            'id' => $t->id,
            'ticket_code' => $t->ticket_code,
            'subject' => $t->subject,
            'category' => $t->category,
            'category_label' => SupportTicket::CATEGORIES[$t->category] ?? $t->category,
            'priority' => $t->priority,
            'status' => $t->status,
            'status_label' => $withRehab && $t->status === 'waiting' ? 'Waiting for rehab' : (SupportTicket::STATUSES[$t->status] ?? $t->status),
            'raised_by' => $t->raiser ? ['id' => $t->raiser->id, 'name' => $t->raiser->name, 'designation' => $t->raiser->designation] : null,
            'last_activity_at' => $t->last_activity_at?->toIso8601String(),
            'last_reply_by_platform' => $t->last_reply_by_platform,
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'unread' => $unread,
        ];
        if ($withRehab && $t->relationLoaded('rehab') && $t->rehab) {
            $row['rehab'] = ['id' => $t->rehab->id, 'name' => $t->rehab->name, 'code' => $t->rehab->code];
        }

        return $row;
    }

    public function presentMessage(SupportMessage $m, string $fileUrlPrefix): array
    {
        return [
            'id' => $m->id,
            'body' => $m->body,
            'is_platform' => $m->is_platform,
            'author' => $m->is_platform ? 'Support team' : ($m->author?->name ?? 'Former staff'),
            'author_id' => $m->user_id,
            'created_at' => $m->created_at?->toIso8601String(),
            'attachments' => $m->attachments->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->original_name, 'mime_type' => $a->mime_type, 'size' => $a->size,
                'is_image' => str_starts_with($a->mime_type, 'image/'),
                'url' => $fileUrlPrefix . $a->id,
            ])->values(),
        ];
    }

    // ---- Email notifications (best effort: a failure never blocks the ticket) ----

    /** Tells every active platform owner about a new ticket or a rehab reply (server .env mailer). */
    public function notifyPlatform(SupportTicket $ticket, Rehab $rehab, bool $isNew): void
    {
        $admins = User::query()->where('is_platform_admin', true)->where('is_active', true)->pluck('email');
        $url = rtrim(config('app.frontend_url'), '/') . '/platform/support/' . $ticket->id;
        foreach ($admins as $email) {
            try {
                Mail::to($email)->send(new SimpleMail(
                    ($isNew ? 'New support ticket ' : 'New reply on ') . $ticket->ticket_code . ' from ' . $rehab->name,
                    $isNew ? 'New support ticket' : 'New reply on a support ticket',
                    [$rehab->name . ' ' . ($isNew ? 'raised a ticket' : 'replied') . ': ' . $ticket->ticket_code . ' — ' . $ticket->subject, 'Sign in to read and reply.'],
                    'Open ticket', $url,
                ));
                EmailLog::query()->create(['rehab_id' => $rehab->id, 'type' => 'support_platform', 'recipient' => $email, 'status' => 'sent']);
            } catch (\Throwable $e) {
                report($e);
                EmailLog::query()->create(['rehab_id' => $rehab->id, 'type' => 'support_platform', 'recipient' => $email, 'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            }
        }
    }

    /** Tells the person who raised the ticket that support replied (through their rehab's own email settings). */
    public function notifyRaiser(SupportTicket $ticket, Rehab $rehab, string $what): void
    {
        $raiser = User::query()->find($ticket->user_id);
        if (! $raiser || ! $raiser->is_active || ! $raiser->email) {
            return;
        }
        $url = rtrim(config('app.frontend_url'), '/') . '/support/' . $ticket->id;
        $this->current->runAs($rehab, fn () => $this->mailer->send('support_reply', $raiser->email, new SimpleMail(
            'Support update on ' . $ticket->ticket_code,
            'Your support ticket was updated',
            ['Ticket ' . $ticket->ticket_code . ' — ' . $ticket->subject, $what, 'Sign in to read it.'],
            'Open ticket', $url, $rehab->name,
        )));
    }
}
