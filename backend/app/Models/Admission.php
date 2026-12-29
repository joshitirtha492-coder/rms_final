<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Admission extends Model
{
    use BelongsToRehab;

    public const PROGRAMS = ['four_months' => 4, 'six_months' => 6, 'one_year' => 12, 'custom' => 0];
    public const CATEGORIES = ['in_house', 'out_house', 'volunteer_staff'];
    public const PROGRAM_LABELS = ['four_months' => 'Four Month', 'six_months' => 'Six Month', 'one_year' => 'One Year', 'custom' => 'Custom'];
    public const CATEGORY_LABELS = ['in_house' => 'In-house', 'out_house' => 'Out-house', 'volunteer_staff' => 'Volunteer staff'];
    public const DISCHARGE_TYPES = ['completed', 'self_discharge', 'referred', 'absconded', 'other'];

    protected $fillable = [
        'patient_id', 'treatment_number', 'admission_date', 'program', 'custom_days', 'expected_discharge_date',
        'discharge_date', 'discharge_reason', 'discharge_type', 'status', 'category', 'monthly_fee',
        'assigned_staff_id', 'remarks', 'recorded_by', 'discharged_by',
        'discharge_condition', 'discharge_summary', 'discharge_medications', 'discharge_advice', 'follow_up_date',
        'handed_over_to', 'handed_over_relationship', 'handed_over_phone',
    ];

    public const DISCHARGE_CONDITIONS = ['improved', 'stable', 'unchanged', 'deteriorated'];

    protected $casts = [
        'admission_date' => 'date:Y-m-d',
        'expected_discharge_date' => 'date:Y-m-d',
        'discharge_date' => 'date:Y-m-d',
        'follow_up_date' => 'date:Y-m-d',
        'monthly_fee' => 'decimal:2',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id')->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function discharger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discharged_by')->withTrashed();
    }

    /** Expected completion date from admission date + programme (month-end safe, like the old system). */
    public static function expectedDischarge(string $admissionDate, string $program, ?int $customDays): ?string
    {
        $date = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $admissionDate);
        if (! $date) {
            return null;
        }
        $months = self::PROGRAMS[$program] ?? 0;
        if ($months > 0) {
            return $date->addMonthsNoOverflow($months)->format('Y-m-d');
        }
        if ($program === 'custom' && $customDays) {
            return $date->addDays($customDays)->format('Y-m-d');
        }

        return null;
    }
}
