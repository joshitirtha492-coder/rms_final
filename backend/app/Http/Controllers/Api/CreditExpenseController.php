<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CreditExpenseController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Expense::query()
            ->where('payment_type', 'credit')
            ->with('creator:id,name')
            ->orderByDesc('expense_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $total = round((float) Expense::query()->where('payment_type', 'credit')->sum('amount'), 2);

        return $this->ok(['rows' => $rows, 'total_credit' => $total]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'expense_at' => ['nullable', 'date'],
        ]);

        $cat = ExpenseCategory::query()->first();
        if (! $cat) {
            $cat = ExpenseCategory::create(['name' => 'General', 'is_active' => true]);
        }

        $expense = Expense::create([
            'category_id' => $cat->id,
            'payment_type' => 'credit',
            'shop_name' => trim($data['shop_name']),
            'description' => trim($data['description']),
            'amount' => $data['amount'],
            'expense_at' => $data['expense_at'] ?? now(),
            'created_by' => $request->user()->id,
        ]);

        return $this->created($expense->load('creator:id,name'), 'Credit expense recorded.');
    }
}
