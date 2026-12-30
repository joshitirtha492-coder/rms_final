<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shareholder extends Model
{
    use BelongsToRehab;

    protected $fillable = [
        'rehab_id',
        'user_id',
        'name',
        'phone',
        'investment_amount',
        'joined_date',
        'notes',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'investment_amount' => 'decimal:2',
        'joined_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
