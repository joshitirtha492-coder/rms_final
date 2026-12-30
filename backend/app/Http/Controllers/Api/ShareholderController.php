<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountPayment;
use App\Models\Expense;
use App\Models\RehabSetting;
use App\Models\Shareholder;
use App\Services\AuditLogger;
use App\Services\BsDate;
use App\Support\CurrentRehab;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class ShareholderController extends Controller
{
    private const SETTING_ENABLED = 'shareholders_enabled';
    private const SETTING_CAPITAL = 'shareholders_total_capital';

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $canAccounts = $user->can('accounts.view') || $user->isRehabAdmin();
        $canExpenses = $user->can('expenses.view') || $user->isRehabAdmin();

        $enabledSetting = RehabSetting::query()->where('key', self::SETTING_ENABLED)->value('value');
        $enabled = $enabledSetting === null ? false : filter_var($enabledSetting, FILTER_VALIDATE_BOOLEAN);

        $capitalSetting = RehabSetting::query()->where('key', self::SETTING_CAPITAL)->value('value');
        $totalCapital = $capitalSetting !== null ? round(max(0, (float) $capitalSetting), 2) : 0.0;

        $current = CarbonImmutable::now()->startOfMonth();
        $fromParam = trim((string) $request->query('from', ''));
        $toParam = trim((string) $request->query('to', ''));

        $useRange = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toParam);
        if ($useRange) {
            $rangeStart = CarbonImmutable::createFromFormat('!Y-m-d', $fromParam)->startOfDay();
            $rangeEnd = CarbonImmutable::createFromFormat('!Y-m-d', $toParam)->endOfDay();
            if ($rangeEnd->lessThan($rangeStart)) {
                [$rangeStart, $rangeEnd] = [$rangeEnd->startOfDay(), $rangeStart->endOfDay()];
            }
            $month = $rangeStart->startOfMonth();
            $nextMonth = $rangeEnd->addSecond();
        } else {
            $month = $this->parseMonth((string) $request->query('month', $current->format('Y-m')));
            $rangeStart = $month->startOfDay();
            $nextMonth = $month->addMonth()->startOfDay();
            $rangeEnd = $nextMonth->subSecond();
        }

        // Build selectable month list starting from the earliest payment/expense or 3 months back.
        $minPayment = $canAccounts ? AccountPayment::query()->min('received_at') : null;
        $minExpense = $canExpenses ? Expense::query()->min('expense_at') : null;
        $candidates = array_filter([$minPayment, $minExpense]);
        $earliest = $candidates ? CarbonImmutable::parse(min($candidates))->startOfMonth() : $current->subMonths(5);
        if ($earliest->greaterThan($current->subMonths(2))) {
            $earliest = $current->subMonths(2);
        }
        $months = [];
        for ($m = $current; $m >= $earliest; $m = $m->subMonth()) {
            $bs = BsDate::fromAd($m->toDateString());
            $months[] = [
                'value' => $m->format('Y-m'),
                'label' => $m->format('F Y'),
                'bs' => $bs ? substr($bs, 0, 7) : null,
            ];
        }

        $tableReady = Schema::hasTable('shareholders');

        $rows = $tableReady
            ? Shareholder::query()
                ->with('staff:id,name,staff_code,designation,phone,is_active')
                ->orderByDesc('is_active')
                ->orderByDesc('investment_amount')
                ->orderBy('name')
                ->get()
            : collect();

        $activeRows = $rows->where('is_active', true);
        $allocatedInvestment = round((float) $activeRows->sum(fn ($s) => (float) $s->investment_amount), 2);

        // Use Total Capital when explicitly set (> 0); otherwise fall back to sum of active investments.
        $hasCustomCapital = $totalCapital > 0;
        $capitalBase = $hasCustomCapital ? $totalCapital : $allocatedInvestment;

        $monthlyIncome = $canAccounts
            ? round((float) AccountPayment::query()->where('received_at', '>=', $rangeStart)->where('received_at', '<', $nextMonth)->sum('amount'), 2)
            : null;
        $cashExpenses = $canExpenses
            ? round((float) Expense::query()->where('expense_at', '>=', $rangeStart)->where('expense_at', '<', $nextMonth)
                ->where(fn ($q) => $q->whereNull('payment_type')->orWhere('payment_type', 'cash'))->sum('amount'), 2)
            : null;
        $creditExpenses = $canExpenses
            ? round((float) Expense::query()->where('expense_at', '>=', $rangeStart)->where('expense_at', '<', $nextMonth)
                ->where('payment_type', 'credit')->sum('amount'), 2)
            : null;
        $monthlyExpenses = $canExpenses ? round($cashExpenses + $creditExpenses, 2) : null;
        $netProfit = ($monthlyIncome !== null && $monthlyExpenses !== null)
            ? round($monthlyIncome - $monthlyExpenses, 2)
            : null;

        $shareholders = $rows->map(function (Shareholder $s) use ($capitalBase, $netProfit) {
            $investment = round((float) $s->investment_amount, 2);
            $ratio = ($s->is_active && $capitalBase > 0) ? ($investment / $capitalBase) : 0.0;
            $sharePercent = round($ratio * 100, 2);
            $profitShare = ($s->is_active && $netProfit !== null && $capitalBase > 0)
                ? round($netProfit * $ratio, 2)
                : null;

            return [
                'id' => $s->id,
                'user_id' => $s->user_id,
                'staff' => $s->staff ? [
                    'id' => $s->staff->id,
                    'name' => $s->staff->name,
                    'staff_code' => $s->staff->staff_code,
                    'designation' => $s->staff->designation,
                    'is_active' => (bool) $s->staff->is_active,
                ] : null,
                'name' => $s->name,
                'phone' => $s->phone,
                'investment_amount' => $investment,
                'share_percentage' => $sharePercent,
                'profit_share' => $profitShare,
                'joined_date' => $s->joined_date?->format('Y-m-d'),
                'notes' => $s->notes,
                'is_active' => (bool) $s->is_active,
            ];
        })->values();

        $totalSharePercent = $capitalBase > 0
            ? round($shareholders->where('is_active', true)->sum('share_percentage'), 2)
            : 0.0;

        $remainingCapital = $hasCustomCapital ? round($totalCapital - $allocatedInvestment, 2) : 0.0;
        $remainingSharePercent = $hasCustomCapital ? round(100 - $totalSharePercent, 2) : 0.0;
        $isOverAllocated = $hasCustomCapital && $allocatedInvestment > ($totalCapital + 0.009);

        $distributedTotal = null;
        $unallocatedProfit = null;
        if ($netProfit !== null && $capitalBase > 0 && $activeRows->isNotEmpty()) {
            $distributedTotal = round($shareholders->where('is_active', true)->sum(fn ($x) => (float) ($x['profit_share'] ?? 0)), 2);
            $unallocatedProfit = $hasCustomCapital ? round($netProfit - $distributedTotal, 2) : 0.0;
        }

        $bsStart = BsDate::fromAd($rangeStart->toDateString());
        $bsEnd = BsDate::fromAd($rangeEnd->toDateString());

        return $this->ok([
            'migration_pending' => ! $tableReady,
            'enabled' => $enabled,
            'month' => $month->format('Y-m'),
            'month_label' => $month->format('F Y'),
            'month_bs' => $bsStart ? substr($bsStart, 0, 7) : null,
            'period' => [
                'from' => $rangeStart->toDateString(),
                'to' => $rangeEnd->toDateString(),
                'from_bs' => $bsStart,
                'to_bs' => $bsEnd,
            ],
            'months' => $months,
            'can_view_finance' => $canAccounts && $canExpenses,
            'can_view_accounts' => $canAccounts,
            'can_view_expenses' => $canExpenses,
            'summary' => [
                'total_shareholders' => $rows->count(),
                'active_shareholders' => $activeRows->count(),
                'total_capital' => $totalCapital,
                'has_custom_capital' => $hasCustomCapital,
                'capital_base' => $capitalBase,
                'total_investment' => $allocatedInvestment,
                'remaining_capital' => $remainingCapital,
                'remaining_share_percent' => $remainingSharePercent,
                'is_over_allocated' => $isOverAllocated,
                'total_share_percent' => $totalSharePercent,
                'monthly_income' => $monthlyIncome,
                'monthly_expenses' => $monthlyExpenses,
                'cash_expenses' => $cashExpenses,
                'credit_expenses' => $creditExpenses,
                'net_profit' => $netProfit,
                'distributed_total' => $distributedTotal,
                'unallocated_profit' => $unallocatedProfit,
            ],
            'shareholders' => $shareholders,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'total_capital' => ['sometimes', 'nullable', 'numeric', 'gte:0', 'max:999999999999'],
        ]);

        if (array_key_exists('enabled', $data)) {
            RehabSetting::query()->updateOrCreate(
                ['key' => self::SETTING_ENABLED],
                ['value' => $data['enabled'] ? '1' : '0']
            );
            $this->audit->log(
                'shareholders_setting_updated',
                ($data['enabled'] ? 'Enabled' : 'Disabled') . ' shareholder profit sharing module'
            );
        }

        if (array_key_exists('total_capital', $data)) {
            $capital = round(max(0, (float) ($data['total_capital'] ?? 0)), 2);
            RehabSetting::query()->updateOrCreate(
                ['key' => self::SETTING_CAPITAL],
                ['value' => (string) $capital]
            );
            $this->audit->log(
                'shareholders_capital_updated',
                'Set total capital to Rs. ' . number_format($capital, 2)
            );
        }

        return $this->ok($data, 'Shareholder settings saved.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureTable();
        $data = $this->validated($request);
        $shareholder = Shareholder::query()->create($data + [
            'rehab_id' => app(CurrentRehab::class)->id(),
            'created_by' => $request->user()->id,
        ]);

        RehabSetting::query()->updateOrCreate(
            ['key' => self::SETTING_ENABLED],
            ['value' => '1']
        );

        $this->audit->log(
            'shareholder_created',
            'Added shareholder ' . $shareholder->name . ' (Rs. ' . number_format((float) $shareholder->investment_amount, 2) . ')',
            $shareholder
        );

        return $this->created($shareholder->load('staff:id,name,staff_code,designation'), 'Shareholder added.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->ensureTable();
        $shareholder = Shareholder::query()->findOrFail($id);
        $data = $this->validated($request);
        $shareholder->fill($data)->save();

        $this->audit->log(
            'shareholder_updated',
            'Updated shareholder ' . $shareholder->name . ' (Rs. ' . number_format((float) $shareholder->investment_amount, 2) . ')',
            $shareholder,
            $this->audit->changes($shareholder)
        );

        return $this->ok($shareholder->fresh()->load('staff:id,name,staff_code,designation'), 'Shareholder updated.');
    }

    public function destroy(int $id): JsonResponse
    {
        $this->ensureTable();
        $shareholder = Shareholder::query()->findOrFail($id);
        $name = $shareholder->name;
        $shareholder->delete();

        $this->audit->log('shareholder_deleted', 'Removed shareholder ' . $name);

        return $this->ok(null, 'Shareholder removed.');
    }

    private function ensureTable(): void
    {
        if (! Schema::hasTable('shareholders')) {
            abort(503, 'Shareholders database table is missing. Please run: php artisan migrate');
        }
    }

    private function validated(Request $request): array
    {
        $rehabId = app(CurrentRehab::class)->id();

        $data = $request->validate([
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('rehab_id', $rehabId)->where('is_platform_admin', false)),
            ],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'investment_amount' => ['required', 'numeric', 'gte:0', 'max:999999999999'],
            'joined_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'investment_amount.gte' => 'Investment amount cannot be negative.',
            'user_id.exists' => 'Selected staff member does not belong to this rehab.',
        ]);

        $data['is_active'] = $data['is_active'] ?? true;
        $data['investment_amount'] = round((float) $data['investment_amount'], 2);

        return $data;
    }

    private function parseMonth(string $value): CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}
