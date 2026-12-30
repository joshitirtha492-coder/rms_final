<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceReport;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Patient;
use App\Models\RehabSetting;
use App\Models\Shareholder;
use App\Models\AccountPayment;
use App\Services\BsDate;
use App\Support\CurrentRehab;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mpdf\Mpdf;

class PdfReportController extends Controller
{
    private const BS_MONTH_NAMES = [
        1 => 'Baishakh (बैशाख)',
        2 => 'Jestha (जेठ)',
        3 => 'Asar (असार)',
        4 => 'Shrawan (साउन)',
        5 => 'Bhadra (भदौ)',
        6 => 'Ashwin (असोज)',
        7 => 'Kartik (कात्तिक)',
        8 => 'Mangsir (मंसिर)',
        9 => 'Poush (पुस)',
        10 => 'Magh (माघ)',
        11 => 'Falgun (फागुन)',
        12 => 'Chaitra (चैत)',
    ];

    public function auditLogs(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);
        $rows = AuditLog::query()->with('user:id,name,email')
            ->where('created_at', '>=', $start)->where('created_at', '<=', $end)
            ->orderByDesc('id')->limit(1000)->get();

        $trs = '';
        foreach ($rows as $r) {
            $bs = BsDate::fromAd($r->created_at?->toDateString()) ?: '';
            $trs .= '<tr>'
                . '<td>' . e($bs) . '<br><small style="color:#64748b">' . e($r->created_at?->format('Y-m-d H:i')) . '</small></td>'
                . '<td>' . e($r->user?->name ?? 'System') . '<br><small style="color:#64748b">' . e($r->user?->email ?? '') . '</small></td>'
                . '<td>' . e(ucwords(str_replace('_', ' ', (string) $r->action))) . '</td>'
                . '<td>' . e($r->description) . '</td>'
                . '<td style="font-family:monospace;font-size:10px">' . e($r->ip_address ?? '') . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px">No audit logs found for this period.</td></tr>';
        }

        $html = $this->layout(
            'Audit Logbook',
            $periodLabel,
            'Total Entries: <strong>' . $rows->count() . '</strong>',
            '<table><thead><tr><th style="width:16%">Date (BS / AD)</th><th style="width:20%">User</th><th style="width:16%">Action</th><th>Description</th><th style="width:13%">IP</th></tr></thead><tbody>' . $trs . '</tbody></table>'
        );

        return $this->pdf($html, "audit-log-{$slug}.pdf", 'L', $request->boolean('preview'));
    }

    public function patients(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);

        $rows = Patient::query()
            ->with(['currentAdmission:id,admission_date,discharge_date,program,category'])
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('created_at', [$start, $end])
                  ->orWhereHas('currentAdmission', fn ($a) => $a->whereBetween('admission_date', [$start->toDateString(), $end->toDateString()]));
            })
            ->orderByDesc('id')->get();

        $trs = '';
        $i = 1;
        foreach ($rows as $p) {
            $adm = $p->currentAdmission;
            $admBs = $adm?->admission_date ? (BsDate::fromAd($adm->admission_date->toDateString()) . ' BS') : '—';
            $trs .= '<tr>'
                . '<td style="text-align:center;color:#64748b">' . $i++ . '</td>'
                . '<td style="font-family:monospace;font-size:10px">' . e($p->patient_code) . '</td>'
                . '<td><strong>' . e($p->full_name) . '</strong></td>'
                . '<td>' . e($p->phone ?: '—') . '</td>'
                . '<td>' . e(ucwords(str_replace('_', ' ', (string) ($adm?->category ?? '—')))) . '</td>'
                . '<td>' . e($admBs) . '</td>'
                . '<td>' . e(ucwords(str_replace('_', ' ', (string) $p->status))) . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:18px">No patient records found for this period.</td></tr>';
        }

        // Clean logbook: Rehab header + date only, NO extra summary section above the table.
        $html = $this->layout(
            'Patient Records Logbook',
            $periodLabel,
            '',
            '<table><thead><tr><th style="width:5%;text-align:center">#</th><th style="width:13%">Code</th><th>Patient Name</th><th style="width:15%">Phone</th><th style="width:16%">Category</th><th style="width:15%">Admission (BS)</th><th style="width:13%">Status</th></tr></thead><tbody>' . $trs . '</tbody></table>'
        );

        return $this->pdf($html, "patient-records-{$slug}.pdf", 'P', $request->boolean('preview'));
    }

    public function expenses(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);
        $rows = Expense::query()->with(['category:id,name', 'creator:id,name'])
            ->where(fn ($q) => $q->whereNull('payment_type')->orWhere('payment_type', 'cash'))
            ->where('expense_at', '>=', $start)->where('expense_at', '<=', $end)
            ->orderByDesc('expense_at')->get();

        $total = round((float) $rows->sum(fn ($e) => (float) $e->amount), 2);
        $trs = '';
        foreach ($rows as $e) {
            $bs = BsDate::fromAd($e->expense_at?->toDateString()) ?: '';
            $trs .= '<tr>'
                . '<td>' . e($bs) . '<br><small style="color:#64748b">' . e($e->expense_at?->format('Y-m-d')) . '</small></td>'
                . '<td>' . e($e->category?->name ?? '—') . '</td>'
                . '<td>' . e($e->description) . '</td>'
                . '<td>' . e($e->creator?->name ?? '—') . '</td>'
                . '<td style="text-align:right;font-weight:bold">Rs. ' . number_format((float) $e->amount, 2) . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px">No cash expenses found for this period.</td></tr>';
        }

        $html = $this->layout(
            'Cash Expense Logbook',
            $periodLabel,
            'Entries: <strong>' . $rows->count() . '</strong> &nbsp;|&nbsp; Total Cash Expenses: <strong>Rs. ' . number_format($total, 2) . '</strong>',
            '<table><thead><tr><th style="width:16%">Date (BS / AD)</th><th style="width:20%">Category</th><th>Description</th><th style="width:18%">Recorded By</th><th style="width:16%;text-align:right">Amount</th></tr></thead><tbody>' . $trs . '</tbody><tfoot><tr><td colspan="4" style="text-align:right;font-weight:bold">Total</td><td style="text-align:right;font-weight:bold">Rs. ' . number_format($total, 2) . '</td></tr></tfoot></table>'
        );

        return $this->pdf($html, "cash-expenses-{$slug}.pdf", 'P', $request->boolean('preview'));
    }

    public function creditExpenses(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);
        $rows = Expense::query()->with(['creator:id,name'])
            ->where('payment_type', 'credit')
            ->where('expense_at', '>=', $start)->where('expense_at', '<=', $end)
            ->orderByDesc('expense_at')->get();

        $total = round((float) $rows->sum(fn ($e) => (float) $e->amount), 2);
        $trs = '';
        foreach ($rows as $e) {
            $bs = BsDate::fromAd($e->expense_at?->toDateString()) ?: '';
            $trs .= '<tr>'
                . '<td>' . e($bs) . '<br><small style="color:#64748b">' . e($e->expense_at?->format('Y-m-d')) . '</small></td>'
                . '<td><strong>' . e($e->shop_name ?? '—') . '</strong></td>'
                . '<td>' . e($e->description) . '</td>'
                . '<td>' . e($e->creator?->name ?? '—') . '</td>'
                . '<td style="text-align:right;font-weight:bold;color:#be123c">Rs. ' . number_format((float) $e->amount, 2) . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px">No credit expenses found for this period.</td></tr>';
        }

        $html = $this->layout(
            'Credit Expense Logbook',
            $periodLabel,
            'Entries: <strong>' . $rows->count() . '</strong> &nbsp;|&nbsp; Total Credit Payable: <strong>Rs. ' . number_format($total, 2) . '</strong>',
            '<table><thead><tr><th style="width:16%">Date (BS / AD)</th><th style="width:22%">Shop / Supplier</th><th>Item / Description</th><th style="width:16%">By</th><th style="width:16%;text-align:right">Amount</th></tr></thead><tbody>' . $trs . '</tbody><tfoot><tr><td colspan="4" style="text-align:right;font-weight:bold">Total Credit</td><td style="text-align:right;font-weight:bold;color:#be123c">Rs. ' . number_format($total, 2) . '</td></tr></tfoot></table>'
        );

        return $this->pdf($html, "credit-expenses-{$slug}.pdf", 'P', $request->boolean('preview'));
    }

    public function attendance(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);
        $rows = AttendanceReport::query()
            ->where('report_date', '>=', $start->toDateString())
            ->where('report_date', '<=', $end->toDateString())
            ->orderByDesc('report_date')->get();

        $trs = '';
        foreach ($rows as $r) {
            $bs = BsDate::fromAd($r->report_date?->toDateString()) ?: '';
            $trs .= '<tr>'
                . '<td>' . e($bs) . '<br><small style="color:#64748b">' . e($r->report_date?->format('Y-m-d')) . '</small></td>'
                . '<td style="text-align:center">' . (int) $r->staff_count . '</td>'
                . '<td style="text-align:center">' . (int) $r->in_house_count . '</td>'
                . '<td style="text-align:center">' . (int) $r->out_house_count . '</td>'
                . '<td style="text-align:center">' . (int) $r->day_care_volunteer_count . '</td>'
                . '<td style="text-align:center">' . (int) $r->family_visit_count . '</td>'
                . '<td style="text-align:center;font-weight:bold">' . (int) $r->total_family_count . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:18px">No attendance reports found for this period.</td></tr>';
        }

        $html = $this->layout(
            'Attendance Report Logbook',
            $periodLabel,
            'Total Days Recorded: <strong>' . $rows->count() . '</strong>',
            '<table><thead><tr><th>Date (BS / AD)</th><th style="text-align:center">Staff</th><th style="text-align:center">In-House</th><th style="text-align:center">Out-House</th><th style="text-align:center">Day Care/Vol.</th><th style="text-align:center">Visits</th><th style="text-align:center">Total Family</th></tr></thead><tbody>' . $trs . '</tbody></table>'
        );

        return $this->pdf($html, "attendance-{$slug}.pdf", 'P', $request->boolean('preview'));
    }

    public function shareholders(Request $request): Response
    {
        [$start, $end, $periodLabel, $slug] = $this->resolvePeriod($request);

        $capitalSetting = RehabSetting::query()->where('key', 'shareholders_total_capital')->value('value');
        $totalCapital = $capitalSetting !== null ? round(max(0, (float) $capitalSetting), 2) : 0.0;

        $rows = Shareholder::query()->with('staff:id,name,designation')->orderByDesc('is_active')->orderByDesc('investment_amount')->get();
        $activeRows = $rows->where('is_active', true);
        $allocated = round((float) $activeRows->sum(fn ($s) => (float) $s->investment_amount), 2);
        $capitalBase = $totalCapital > 0 ? $totalCapital : $allocated;

        $income = round((float) AccountPayment::query()->where('received_at', '>=', $start)->where('received_at', '<=', $end)->sum('amount'), 2);
        $expenses = round((float) Expense::query()->where('expense_at', '>=', $start)->where('expense_at', '<=', $end)->sum('amount'), 2);
        $net = round($income - $expenses, 2);

        $trs = '';
        $dist = 0.0;
        $pctSum = 0.0;
        foreach ($rows as $s) {
            $inv = round((float) $s->investment_amount, 2);
            $ratio = ($s->is_active && $capitalBase > 0) ? ($inv / $capitalBase) : 0.0;
            $pct = round($ratio * 100, 2);
            $share = ($s->is_active && $capitalBase > 0) ? round($net * $ratio, 2) : 0.0;
            if ($s->is_active) {
                $dist += $share;
                $pctSum += $pct;
            }
            $bsJoin = $s->joined_date ? (BsDate::fromAd($s->joined_date->toDateString()) . ' BS') : '—';
            $trs .= '<tr>'
                . '<td><strong>' . e($s->name) . '</strong><br><small style="color:#64748b">' . e($s->staff ? ($s->staff->designation ?: 'Staff') : 'External') . ($s->phone ? ' · ' . e($s->phone) : '') . '</small></td>'
                . '<td>' . e($bsJoin) . '</td>'
                . '<td style="text-align:right">Rs. ' . number_format($inv, 2) . '</td>'
                . '<td style="text-align:right">' . number_format($pct, 2) . '%</td>'
                . '<td style="text-align:right;font-weight:bold;color:' . ($share >= 0 ? '#047857' : '#be123c') . '">Rs. ' . number_format($share, 2) . '</td>'
                . '<td style="text-align:center">' . ($s->is_active ? 'Active' : 'Inactive') . '</td>'
                . '</tr>';
        }
        if ($trs === '') {
            $trs = '<tr><td colspan="6" style="text-align:center;color:#64748b;padding:18px">No shareholders recorded yet.</td></tr>';
        }

        $summary = 'Total Capital: <strong>Rs. ' . number_format($capitalBase, 2) . '</strong>'
            . ' &nbsp;|&nbsp; Income: <strong>Rs. ' . number_format($income, 2) . '</strong>'
            . ' &nbsp;|&nbsp; Expenses: <strong>Rs. ' . number_format($expenses, 2) . '</strong>'
            . ' &nbsp;|&nbsp; Net: <strong style="color:' . ($net >= 0 ? '#047857' : '#be123c') . '">Rs. ' . number_format($net, 2) . '</strong>';

        $html = $this->layout(
            'Shareholders & Profit Share Report',
            $periodLabel,
            $summary,
            '<table><thead><tr><th>Shareholder</th><th style="width:15%">Since (BS)</th><th style="width:16%;text-align:right">Investment</th><th style="width:10%;text-align:right">Share %</th><th style="width:17%;text-align:right">Profit / Loss Share</th><th style="width:10%;text-align:center">Status</th></tr></thead><tbody>' . $trs . '</tbody><tfoot><tr><td colspan="2" style="font-weight:bold">Total (Active)</td><td style="text-align:right;font-weight:bold">Rs. ' . number_format($allocated, 2) . '</td><td style="text-align:right;font-weight:bold">' . number_format($pctSum, 2) . '%</td><td style="text-align:right;font-weight:bold;color:' . ($dist >= 0 ? '#047857' : '#be123c') . '">Rs. ' . number_format($dist, 2) . '</td><td /></tr></tfoot></table>'
        );

        return $this->pdf($html, "shareholders-{$slug}.pdf", 'P', $request->boolean('preview'));
    }

    private function resolvePeriod(Request $request): array
    {
        $bsYear = (int) $request->query('bs_year', 0);
        $bsMonth = (int) $request->query('bs_month', 0);

        if ($bsYear >= 1970 && $bsYear <= 2095) {
            if ($bsMonth >= 1 && $bsMonth <= 12) {
                $fromBs = sprintf('%04d-%02d-01', $bsYear, $bsMonth);
                $days = $this->daysInBsMonth($bsYear, $bsMonth);
                $toBs = sprintf('%04d-%02d-%02d', $bsYear, $bsMonth, $days);
                $fromAd = BsDate::toAd($fromBs);
                $toAd = BsDate::toAd($toBs);
                $label = self::BS_MONTH_NAMES[$bsMonth] . " {$bsYear} BS ({$fromAd} to {$toAd} AD)";

                return [
                    CarbonImmutable::createFromFormat('!Y-m-d', $fromAd)->startOfDay(),
                    CarbonImmutable::createFromFormat('!Y-m-d', $toAd)->endOfDay(),
                    $label,
                    "{$bsYear}-" . str_pad((string) $bsMonth, 2, '0', STR_PAD_LEFT),
                ];
            }

            // Full BS year
            $fromBs = sprintf('%04d-01-01', $bsYear);
            $lastDays = $this->daysInBsMonth($bsYear, 12);
            $toBs = sprintf('%04d-12-%02d', $bsYear, $lastDays);
            $fromAd = BsDate::toAd($fromBs);
            $toAd = BsDate::toAd($toBs);
            $label = "Full Year {$bsYear} BS ({$fromAd} to {$toAd} AD)";

            return [
                CarbonImmutable::createFromFormat('!Y-m-d', $fromAd)->startOfDay(),
                CarbonImmutable::createFromFormat('!Y-m-d', $toAd)->endOfDay(),
                $label,
                "year-{$bsYear}",
            ];
        }

        // Default: current AD month
        $start = CarbonImmutable::now()->startOfMonth()->startOfDay();
        $end = $start->endOfMonth()->endOfDay();
        $bsS = BsDate::fromAd($start->toDateString());
        $bsE = BsDate::fromAd($end->toDateString());

        return [$start, $end, "{$bsS} to {$bsE} BS ({$start->format('Y-m-d')} to {$end->format('Y-m-d')} AD)", $start->format('Y-m')];
    }

    private function daysInBsMonth(int $year, int $month): int
    {
        static $map = null;
        if ($map === null) {
            $map = json_decode(file_get_contents(resource_path('data/bs-calendar.json')), true);
        }

        return (int) ($map[$year][$month - 1] ?? 30);
    }

    private function layout(string $title, string $periodLabel, string $summaryHtml, string $bodyHtml): string
    {
        $rehab = app(CurrentRehab::class)->get();
        $rehabName = $rehab?->name ?? 'Rehabilitation Centre';
        $metaParts = array_filter([
            $rehab?->address,
            $rehab?->phone ? 'Tel: ' . $rehab->phone : null,
            $rehab?->email,
            $rehab?->pan_vat_number ? 'PAN/VAT: ' . $rehab->pan_vat_number : null,
        ]);
        $rehabMeta = $metaParts ? '<div class="rehab-meta">' . e(implode('  •  ', $metaParts)) . '</div>' : '';
        $generated = now()->format('Y-m-d H:i') . ' (' . (BsDate::fromAd(now()) ?: '') . ' BS)';
        $summaryBlock = $summaryHtml !== '' ? '<div class="summary">' . $summaryHtml . '</div>' : '';

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
            body { font-family: sans-serif; font-size: 11px; color: #1e293b; }
            .header { border-bottom: 2px solid #0d9488; padding-bottom: 10px; margin-bottom: 14px; }
            .header-top { width: 100%; border-collapse: collapse; margin: 0; }
            .header-top td { border: none; padding: 0; vertical-align: top; }
            .rehab { font-size: 18px; font-weight: bold; color: #0f172a; }
            .rehab-meta { font-size: 9.5px; color: #475569; margin-top: 2px; }
            .title { font-size: 13px; color: #0d9488; font-weight: bold; margin-top: 6px; }
            .date-box { text-align: right; font-size: 9.5px; color: #334155; }
            .summary { background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 11px; }
            table { width: 100%; border-collapse: collapse; margin-top: 6px; }
            th { background: #0f172a; color: #ffffff; text-align: left; padding: 7px 6px; font-size: 10px; }
            td { border-bottom: 1px solid #e2e8f0; padding: 6px; vertical-align: top; }
            tfoot td { background: #f8fafc; border-top: 2px solid #cbd5e1; }
            .footer { margin-top: 16px; font-size: 9px; color: #64748b; text-align: right; border-top: 1px solid #e2e8f0; padding-top: 6px; }
        </style></head><body>'
            . '<div class="header">'
            . '<table class="header-top"><tr>'
            . '<td>'
            . '<div class="rehab">' . e($rehabName) . '</div>'
            . $rehabMeta
            . '<div class="title">' . e($title) . '</div>'
            . '</td>'
            . '<td class="date-box">'
            . '<div><strong>Period:</strong><br>' . e($periodLabel) . '</div>'
            . '<div style="margin-top:4px"><strong>Printed:</strong> ' . e($generated) . '</div>'
            . '</td>'
            . '</tr></table>'
            . '</div>'
            . $summaryBlock
            . $bodyHtml
            . '<div class="footer">' . e($rehabName) . ' · Generated on ' . e($generated) . '</div>'
            . '</body></html>';
    }

    private function pdf(string $html, string $filename, string $orientation = 'P', bool $inline = false): Response
    {
        $tmpDir = storage_path('app/mpdf');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-' . $orientation,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 12,
            'tempDir' => $tmpDir,
        ]);
        $mpdf->WriteHTML($html);
        $content = $mpdf->Output('', 'S');
        $disposition = $inline ? 'inline' : 'attachment';

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }
}
