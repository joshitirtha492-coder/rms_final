<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A help-center ticket raised by rehab staff and answered by the platform owner. */
class SupportTicket extends Model
{
    use BelongsToRehab;

    public const CATEGORIES = [
        'technical' => 'Something is not working',
        'account' => 'Login or account',
        'data' => 'Wrong data / correction',
        'billing' => 'Subscription or billing',
        'feature' => 'Request a feature',
        'other' => 'Other',
    ];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    public const STATUSES = [
        'open' => 'Open',
        'in_progress' => 'In progress',
        'waiting' => 'Waiting for your reply',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ];

    /** Statuses that still need work from the platform side. */
    public const ACTIVE = ['open', 'in_progress'];

    protected $fillable = ['ticket_code', 'user_id', 'subject', 'category', 'priority', 'status', 'last_activity_at', 'last_reply_by_platform', 'resolved_at', 'idempotency_key'];
    protected $hidden = ['idempotency_key'];
    protected $casts = ['last_activity_at' => 'datetime', 'resolved_at' => 'datetime', 'last_reply_by_platform' => 'boolean'];

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id')->orderBy('created_at')->orderBy('id');
    }
}
