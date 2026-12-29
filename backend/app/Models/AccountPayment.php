<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An installment payment on a patient's account (ledger). Payments are permanent: never edited or deleted. */
class AccountPayment extends Model
{
    use BelongsToRehab;

    public const METHODS = ['Cash', 'Bank Transfer', 'Digital Wallet', 'Cheque', 'Other'];

    protected $fillable = ['patient_id', 'amount', 'is_advance', 'discount_amount', 'discount_reason', 'method', 'reference', 'notes', 'idempotency_key', 'received_by', 'received_at'];
    protected $hidden = ['idempotency_key'];
    protected $casts = ['amount' => 'decimal:2', 'is_advance' => 'boolean', 'discount_amount' => 'decimal:2', 'received_at' => 'datetime'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }
}
