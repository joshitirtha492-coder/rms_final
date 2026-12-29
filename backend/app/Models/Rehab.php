<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rehab extends Model
{
    use SoftDeletes;

    /** Days before expiry when a subscription is flagged "expiring soon". */
    public const EXPIRING_SOON_DAYS = 15;

    public const SUBSCRIPTION_STATES = [
        'active' => 'Active',
        'expiring_soon' => 'Expiring soon',
        'payment_due' => 'Payment due',
        'expired' => 'Expired',
        'on_hold' => 'On hold (unpaid)',
        'suspended' => 'Suspended',
        'not_set' => 'Not set',
    ];

    protected $fillable = [
        'name', 'name_ne', 'code', 'email', 'phone', 'address', 'pan_vat_number',
        'logo_path', 'status', 'suspended_reason', 'suspension_type', 'suspended_at', 'deleted_reason', 'deleted_by', 'created_by',
        'subscription_plan', 'subscription_fee', 'subscription_starts_at', 'subscription_due_at',
        'subscription_expires_at', 'subscription_notes',
    ];

    protected $casts = [
        'subscription_fee' => 'decimal:2',
        'subscription_starts_at' => 'datetime',
        'subscription_due_at' => 'datetime',
        'subscription_expires_at' => 'datetime',
        'suspended_at' => 'datetime',
    ];

    public const SUSPENSION_TYPES = ['payment', 'other'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ! $this->trashed();
    }

    /** Folder that holds this rehab's private files (documents, photos, logo). */
    public function storageRoot(): string
    {
        return 'rehabs/' . $this->id;
    }

    public function isOnPaymentHold(): bool
    {
        return $this->status === 'suspended' && $this->suspension_type === 'payment';
    }

    /** What a rehab's staff are told when their rehab is switched off (only after a correct password). */
    public function blockedMessage(): string
    {
        return $this->isOnPaymentHold()
            ? 'Access for this rehab is on hold until the software subscription is paid. Your data is safe. Please contact the platform administrator.'
            : 'Access for this rehab is currently suspended. Contact the platform administrator.';
    }

    /** Subscription state worked out from the dates, the owner's suspend switch winning over everything. */
    public function subscriptionState(): string
    {
        if ($this->status === 'suspended') {
            return $this->suspension_type === 'payment' ? 'on_hold' : 'suspended';
        }
        if (! $this->subscription_expires_at) {
            return 'not_set';
        }
        $now = now();
        if ($this->subscription_expires_at->lessThanOrEqualTo($now)) {
            return 'expired';
        }
        if ($this->subscription_due_at && $this->subscription_due_at->lessThanOrEqualTo($now)) {
            return 'payment_due';
        }
        if ($this->subscription_expires_at->lessThanOrEqualTo($now->copy()->addDays(self::EXPIRING_SOON_DAYS))) {
            return 'expiring_soon';
        }

        return 'active';
    }

    /** Subscription block sent to the platform owner's screens. */
    public function subscriptionSummary(): array
    {
        $state = $this->subscriptionState();
        $expires = $this->subscription_expires_at;

        return [
            'plan' => $this->subscription_plan,
            'fee' => $this->subscription_fee,
            'starts_at' => $this->subscription_starts_at?->toIso8601String(),
            'due_at' => $this->subscription_due_at?->toIso8601String(),
            'expires_at' => $expires?->toIso8601String(),
            'notes' => $this->subscription_notes,
            'on_hold' => $this->isOnPaymentHold(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'state' => $state,
            'state_label' => self::SUBSCRIPTION_STATES[$state],
            // Whole days until expiry (negative once expired); null when no expiry is set.
            'days_left' => $expires ? (int) floor(now()->diffInDays($expires, false)) : null,
        ];
    }
}
