<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountPayment;
use App\Models\Admission;
use App\Models\Expense;
use App\Models\Patient;
use App\Models\User;
use App\Services\PatientUpgradeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard, as in the original system. Patient figures need patients.view; fee figures need accounts.view;
 * expense figures need expenses.view. Anything not allowed is sent as null and shown as "Restricted".
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, PatientUpgradeService $upgrades): JsonResponse
    {
        $user = $request->user();
        $canPatients = $user->can('patients.view');
        $canAccounts = $user->can('accounts.view');
        $canExpenses = $user->can('expenses.view');
        $now = CarbonImmutable::now();
        $monthStart = $now->startOfMonth();
        $nextMonth = $monthStart->addMonth();
        $rangeStart = $monthStart->subMonths(5);
        $months = collect(range(0, 5))->map(fn ($i) => $rangeStart->addMonths($i));

        $out = [
            'month_label' => $monthStart->format('F Y'),
            'can' => ['patients' => $canPatients, 'accounts' => $canAccounts, 'expenses' => $canExpenses],
            'cards' => [], 'admissions_chart' => [], 'finance_chart' => [], 'patient_types' => null,
            'monthly' => null, 'recent_patients' => [], 'recent_activity' => [],
        ];

        $ym = fn (string $col): string => DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$col})"
            : "DATE_FORMAT({$col}, '%Y-%m')";

        if ($canPatients) {
            $upgrades->processDue();
            $byCategory = Admission::query()->where('status', 'in_treatment')
                ->whereIn('id', Patient::query()->select('current_admission_id')->where('status', 'in_treatment'))
                ->selectRaw('category, COUNT(*) c')->groupBy('category')->pluck('c', 'category');
            $earlyDischarges = Admission::query()->whereIn('id', Patient::query()->select('current_admission_id')->where('status', 'discharged'))
                ->whereNotNull('discharge_date')->whereNotNull('expected_discharge_date')
                ->whereColumn('discharge_date', '<', 'expected_discharge_date')->count();
            $out['cards'] += [
                'total_patients' => Patient::query()->count(),
                'active_patients' => Patient::query()->where('status', 'in_treatment')->count(),
                'active_by_category' => ['in_house' => (int) ($byCategory['in_house'] ?? 0), 'out_house' => (int) ($byCategory['out_house'] ?? 0), 'volunteer_staff' => (int) ($byCategory['volunteer_staff'] ?? 0)],
                'total_staff' => User::staff()->where('is_active', true)->count(),
                'discharged_patients' => Patient::query()->where('status', 'discharged')->count(),
                'early_discharges' => $earlyDischarges,
            ];
            $out['patient_types'] = $out['cards']['active_by_category'];

            $adm = Admission::query()->where('admission_date', '>=', $rangeStart->toDateString())->where('admission_date', '<', $nextMonth->toDateString())
                ->selectRaw("{$ym('admission_date')} m, SUM(CASE WHEN treatment_number = 1 THEN 1 ELSE 0 END) n, SUM(CASE WHEN treatment_number > 1 THEN 1 ELSE 0 END) r")->groupBy('m')->get()->keyBy('m');
            $out['admissions_chart'] = $months->map(fn ($m) => ['label' => $m->format('M'), 'month' => $m->format('F Y'),
                'new' => (int) ($adm[$m->format('Y-m')]->n ?? 0), 'returning' => (int) ($adm[$m->format('Y-m')]->r ?? 0)])->values();

            $out['recent_patients'] = Patient::query()->with(['currentAdmission:id,admission_date,program,category', 'currentAdmission.assignedStaff:id,name'])
                ->latest('id')->limit(8)->get()->map(fn ($p) => [
                    'id' => $p->id, 'patient_code' => $p->patient_code, 'full_name' => $p->full_name, 'status' => $p->status,
                    'photo_url' => $p->photo_path ? ('/api/patients/' . $p->id . '/photo') : null,
                    'program' => $p->currentAdmission?->program, 'category' => $p->currentAdmission?->category,
                    'admission_date' => $p->currentAdmission?->admission_date?->format('Y-m-d'),
                    'assigned_staff' => $p->currentAdmission?->assignedStaff?->name,
                ]);
        }

        $fees = $canAccounts ? AccountPayment::query()->where('received_at', '>=', $rangeStart)->where('received_at', '<', $nextMonth)
            ->selectRaw("{$ym('received_at')} m, SUM(amount) t")->groupBy('m')->pluck('t', 'm') : collect();
        $exps = $canExpenses ? Expense::query()->where('expense_at', '>=', $rangeStart)->where('expense_at', '<', $nextMonth)
            ->selectRaw("{$ym('expense_at')} m, SUM(amount) t")->groupBy('m')->pluck('t', 'm') : collect();
        $out['finance_chart'] = $months->map(fn ($m) => ['label' => $m->format('M'), 'month' => $m->format('F Y'),
            'fees' => $canAccounts ? round((float) ($fees[$m->format('Y-m')] ?? 0), 2) : null,
            'expenses' => $canExpenses ? round((float) ($exps[$m->format('Y-m')] ?? 0), 2) : null])->values();

        $monthlyIncome = $canAccounts ? round((float) ($fees[$monthStart->format('Y-m')] ?? 0), 2) : null;
        $monthlyExpenses = $canExpenses ? round((float) ($exps[$monthStart->format('Y-m')] ?? 0), 2) : null;
        $out['cards']['total_fee_collection'] = $canAccounts ? round((float) AccountPayment::query()->sum('amount'), 2) : null;
        $out['cards']['monthly_income'] = $monthlyIncome;
        $cashExpenses = $canExpenses ? round((float) Expense::query()->where(fn ($q) => $q->whereNull('payment_type')->orWhere('payment_type', 'cash'))->sum('amount'), 2) : null;
        $creditExpenses = $canExpenses ? round((float) Expense::query()->where('payment_type', 'credit')->sum('amount'), 2) : null;
        $out['cards']['total_expenses'] = $canExpenses ? round((float) ($cashExpenses + $creditExpenses), 2) : null;
        $out['cards']['cash_expenses'] = $cashExpenses;
        $out['cards']['credit_expenses'] = $creditExpenses;
        $totalInc = $out['cards']['total_income'] ?? null;
        $out['cards']['net_balance'] = ($totalInc !== null && $canExpenses) ? round((float) ($totalInc - $cashExpenses - $creditExpenses), 2) : null;
        $out['monthly'] = [
            'income' => $monthlyIncome, 'expenses' => $monthlyExpenses,
            'net' => $monthlyIncome !== null && $monthlyExpenses !== null ? round($monthlyIncome - $monthlyExpenses, 2) : null,
        ];

        // Recent activity: the five latest events the person may see.
        $events = collect();
        if ($canPatients) {
            Patient::query()->latest('id')->limit(8)->get(['id', 'full_name', 'patient_code', 'created_at'])->each(fn ($p) => $events->push(
                ['kind' => 'patient', 'title' => 'New patient registered: ' . $p->full_name, 'detail' => $p->patient_code, 'at' => $p->created_at, 'link' => '/patients/' . $p->id]));
            Admission::query()->with('patient:id,full_name')->whereNotNull('discharge_date')->orderByDesc('discharge_date')->orderByDesc('id')->limit(8)->get()->each(fn ($a) => $events->push(
                ['kind' => 'discharge', 'title' => 'Patient discharged: ' . $a->patient?->full_name, 'detail' => '', 'at' => $a->updated_at, 'link' => '/patients/' . $a->patient_id]));
        }
        if ($canAccounts) {
            AccountPayment::query()->with('patient:id,full_name')->latest('received_at')->limit(8)->get()->each(fn ($p) => $events->push(
                ['kind' => 'payment', 'title' => 'Payment received: ' . $p->patient?->full_name, 'detail' => (float) $p->amount, 'at' => $p->received_at, 'link' => '/accounts/' . $p->patient_id]));
        }
        if ($canExpenses) {
            Expense::query()->latest('expense_at')->limit(8)->get()->each(fn ($e) => $events->push(
                ['kind' => 'expense', 'title' => 'Expense recorded: ' . $e->description, 'detail' => (float) $e->amount, 'at' => $e->expense_at, 'link' => '/expenses']));
        }
        $out['recent_activity'] = $events->sortByDesc(fn ($e) => $e['at']?->timestamp ?? 0)->take(5)
            ->map(fn ($e) => ['at' => $e['at']?->toIso8601String()] + $e)->values();

        return $this->ok($out);
    }
}
