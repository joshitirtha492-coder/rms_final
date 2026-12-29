<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A charge on a patient's account (ledger). Charges are permanent: never edited or deleted. */
class AccountCharge extends Model
{
    use BelongsToRehab;

    public const CATEGORIES = [
        'admission_fee' => 'Admission Fee',
        'monthly_fee' => 'Monthly Fee',
        'medical_medicine' => 'Medical & Medicine Fee',
        'doctor_charge' => 'Doctor Charge',
        'other_charge' => 'Other Charge (Custom)',
    ];

    protected $fillable = ['patient_id', 'category', 'billing_month', 'description', 'amount', 'idempotency_key', 'created_by'];
    protected $hidden = ['idempotency_key'];
    protected $casts = ['amount' => 'decimal:2', 'billing_month' => 'date:Y-m-d'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
