<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Patient extends Model
{
    use BelongsToRehab;

    public const GENDERS = ['male', 'female', 'other'];
    public const RELATIONSHIPS = ['Father', 'Mother', 'Brother', 'Sister', 'Spouse', 'Son', 'Daughter', 'Guardian', 'Relative', 'Friend', 'Other'];

    protected $fillable = [
        'patient_code', 'full_name', 'phone', 'email', 'dob_bs', 'dob_ad', 'age', 'gender', 'blood_group',
        'citizenship_number', 'province', 'district', 'local_level_code', 'ward_number', 'tole',
        'responsible_name', 'responsible_relationship', 'responsible_phone', 'responsible_telephone',
        'responsible_province', 'responsible_district', 'responsible_local_level_code', 'responsible_ward_number',
        'responsible_tole', 'referred_by', 'substance_history', 'medical_history', 'intake_notes', 'status',
        'current_admission_id', 'photo_path', 'created_by', 'updated_by', 'idempotency_key',
    ];

    protected $hidden = ['idempotency_key'];

    protected $casts = ['dob_ad' => 'date:Y-m-d'];

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class)->orderByDesc('treatment_number');
    }

    public function currentAdmission(): BelongsTo
    {
        return $this->belongsTo(Admission::class, 'current_admission_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(AccountCharge::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AccountPayment::class);
    }

    public function categoryChanges(): HasMany
    {
        return $this->hasMany(PatientCategoryChange::class)->orderByDesc('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
