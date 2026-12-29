<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use BelongsToRehab;

    public const DEFAULTS = ['Vegetables', 'Rice Expenses', 'Grocery Expenses', 'Other / Miscellaneous Expenses'];

    protected $fillable = ['name', 'is_system', 'is_active'];

    protected $casts = ['is_system' => 'boolean', 'is_active' => 'boolean'];
}
