<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRehab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An expense. Only the current month is open; earlier months are closed and read-only. */
class Expense extends Model
{
    use BelongsToRehab;

    protected $fillable = ['category_id', 'payment_type', 'shop_name', 'description', 'amount', 'expense_at', 'idempotency_key', 'created_by'];
    protected $hidden = ['idempotency_key'];
    protected $casts = ['amount' => 'decimal:2', 'expense_at' => 'datetime'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
