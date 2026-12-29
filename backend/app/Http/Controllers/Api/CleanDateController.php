<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CleanDateController extends Controller
{
    private function fmtDate(mixed $val): ?string
    {
        if (! $val) {
            return null;
        }
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }
        return substr((string) $val, 0, 10);
    }

    public function index(): JsonResponse
    {
        $rows = collect();
        $today = Carbon::today();

        // Staff members (use clean_date if set, otherwise joining_date)
        $staff = User::staff()->orderBy('name')->get();
        foreach ($staff as $u) {
            $cleanDate = $this->fmtDate($u->clean_date) ?? $this->fmtDate($u->joining_date);
            $isRelapsed = (bool) $u->is_relapsed;
            $relapsedAt = $this->fmtDate($u->relapsed_at);
            $days = ($cleanDate && ! $isRelapsed) ? max(0, (int) Carbon::parse($cleanDate)->diffInDays($today, false)) : 0;

            $rows->push([
                'key' => 'staff-' . $u->id,
                'id' => $u->id,
                'type' => 'staff',
                'type_label' => 'Staff',
                'code' => $u->staff_code ?: ('STF-' . $u->id),
                'name' => $u->name,
                'clean_date' => $cleanDate,
                'days_clean' => $days,
                'status' => $isRelapsed ? 'relapsed' : 'clean',
                'is_relapsed' => $isRelapsed,
                'relapsed_at' => $relapsedAt,
                'sub_status' => $u->designation ?: 'Staff',
            ]);
        }

        // All patients (in-treatment & discharged) - clean days keep counting in real time until relapsed
        $patients = Patient::query()->with('currentAdmission:id,patient_id,admission_date,treatment_number')->orderBy('full_name')->get();
        foreach ($patients as $p) {
            $cleanDate = $this->fmtDate($p->currentAdmission?->admission_date) ?? $this->fmtDate($p->created_at);
            $isRelapsed = (bool) $p->is_relapsed;
            $relapsedAt = $this->fmtDate($p->relapsed_at);
            $days = ($cleanDate && ! $isRelapsed) ? max(0, (int) Carbon::parse($cleanDate)->diffInDays($today, false)) : 0;

            $rows->push([
                'key' => 'patient-' . $p->id,
                'id' => $p->id,
                'type' => 'patient',
                'type_label' => $p->status === 'in_treatment' ? 'In Treatment' : 'Discharged',
                'code' => $p->patient_code,
                'name' => $p->full_name,
                'clean_date' => $cleanDate,
                'days_clean' => $days,
                'status' => $isRelapsed ? 'relapsed' : 'clean',
                'is_relapsed' => $isRelapsed,
                'relapsed_at' => $relapsedAt,
                'sub_status' => $p->status === 'in_treatment' ? 'In Treatment' : 'Discharged',
            ]);
        }

        return $this->ok($rows->values());
    }

    public function relapse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:staff,patient'],
            'id' => ['required', 'integer'],
            'relapsed_at' => ['nullable', 'date'],
        ]);

        $relapseDate = $data['relapsed_at'] ?? now()->toDateString();

        if ($data['type'] === 'staff') {
            $u = User::staff()->findOrFail($data['id']);
            $u->forceFill(['is_relapsed' => true, 'relapsed_at' => $relapseDate])->save();
            return $this->ok(['id' => $u->id, 'relapsed_at' => $relapseDate], 'Marked as relapsed.');
        }

        $p = Patient::query()->findOrFail($data['id']);
        $p->forceFill(['is_relapsed' => true, 'relapsed_at' => $relapseDate])->save();
        return $this->ok(['id' => $p->id, 'relapsed_at' => $relapseDate], 'Marked as relapsed.');
    }
}
