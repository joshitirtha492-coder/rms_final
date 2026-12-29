<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly Expense Management, as in the original system: pick a report month, see the category-wise
 * summary and transaction history. Expenses can only be recorded in the current open month;
 * past months are closed and read-only. Each month can be downloaded as CSV (replaces the old archive files).
 */
class ExpenseController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $current = CarbonImmutable::now()->startOfMonth();
        $month = $this->month((string) $request->query('month', $current->format('Y-m')));
        [$start, $end] = [$month, $month->addMonth()];

        $first = Expense::query()->min('expense_at');
        $cursor = $first ? CarbonImmutable::parse($first)->startOfMonth() : $current;
        $months = [];
        for ($m = $current; $m >= $cursor; $m = $m->subMonth()) {
            $months[] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
        }

        $expenses = Expense::query()->with(['category:id,name', 'creator:id,name'])
            ->where('expense_at', '>=', $start)->where('expense_at', '<', $end)
            ->orderByDesc('expense_at')->orderByDesc('id')->get();
        $summary = $expenses->groupBy('category_id')->map(fn ($rows) => [
            'category' => $rows->first()->category?->name, 'entries' => $rows->count(),
            'total' => round($rows->sum(fn ($e) => (float) $e->amount), 2),
        ])->sortByDesc('total')->values();

        return $this->ok([
            'month' => $month->format('Y-m'), 'month_label' => $month->format('F Y'),
            'is_open' => $month->equalTo($current), 'months' => $months,
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderByDesc('is_system')->orderBy('name')->get(['id', 'name', 'is_system']),
            'summary' => $summary,
            'total' => round($expenses->sum(fn ($e) => (float) $e->amount), 2),
            'expenses' => $expenses->map(fn ($e) => [
                'id' => $e->id, 'expense_at' => $e->expense_at->toIso8601String(), 'category' => $e->category?->name,
                'description' => $e->description, 'amount' => (float) $e->amount, 'recorded_by' => $e->creator?->name,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('rehab_id', app(\App\Support\CurrentRehab::class)->id())->where('is_active', true)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
        ], [
            'category_id.required' => 'Select an expense category.', 'category_id.exists' => 'The selected expense category is no longer available.',
            'amount.regex' => 'Enter a positive amount with up to two decimal places.', 'amount.gt' => 'Enter a positive amount with up to two decimal places.',
        ]);
        $key = (string) $request->header('Idempotency-Key', '');
        $key = preg_match('/^[A-Za-z0-9-]{16,64}$/', $key) ? $key : null;
        if ($key && ($existing = Expense::query()->where('idempotency_key', $key)->first())) {
            return $this->ok($existing, 'Expense already recorded.');
        }
        // Always recorded now, so it can only ever land in the current open month.
        $expense = Expense::query()->create($data + ['expense_at' => now(), 'idempotency_key' => $key, 'created_by' => $request->user()->id]);
        $this->audit->log('expense_recorded', 'Expense Rs. ' . number_format((float) $data['amount'], 2) . ': ' . $data['description'], $expense);

        return $this->created($expense, 'Expense saved.');
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100']]);
        $name = preg_replace('/\s+/', ' ', trim($data['name']));
        if (ExpenseCategory::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['name' => 'An expense category with that name already exists.']);
        }
        $category = ExpenseCategory::query()->create(['name' => $name, 'is_system' => false, 'is_active' => true]);
        $this->audit->log('expense_category_added', 'Added expense category ' . $name, $category);

        return $this->created($category, 'Category added.');
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month((string) $request->query('month', now()->format('Y-m')));
        $rows = Expense::query()->with(['category:id,name', 'creator:id,name'])
            ->where('expense_at', '>=', $month)->where('expense_at', '<', $month->addMonth())->orderBy('expense_at')->get();
        $this->audit->log('expenses_exported', 'Downloaded expenses for ' . $month->format('F Y'));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Nepali text correctly
            fputcsv($out, ['Date & Time', 'Category', 'Description', 'Amount (NPR)', 'Recorded By']);
            foreach ($rows as $e) {
                // Prefix risky leading characters so spreadsheet apps never run cell content as a formula.
                $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v;
                fputcsv($out, [$e->expense_at->format('Y-m-d H:i'), $safe($e->category?->name), $safe($e->description), number_format((float) $e->amount, 2, '.', ''), $safe($e->creator?->name)]);
            }
            fputcsv($out, ['', '', 'Monthly total', number_format($rows->sum(fn ($e) => (float) $e->amount), 2, '.', ''), '']);
            fclose($out);
        }, 'expenses-' . $month->format('Y-m') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function month(string $value): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            throw ValidationException::withMessages(['month' => 'Choose a valid report month.']);
        }

        return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
    }
}
