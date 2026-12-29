<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceReport extends Model
{
    use BelongsToRehab;

    protected $fillable = [
        'report_date',
        'staff_count',
        'in_house_count',
        'out_house_count',
        'day_care_volunteer_count',
        'family_visit_count',
        'total_family_count',
        'custom_items',
        'grand_total',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'report_date' => 'date:Y-m-d',
        'custom_items' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
