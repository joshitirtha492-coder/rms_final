<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Patient;
use App\Models\PatientCategoryChange;
use Illuminate\Support\Facades\DB;

/**
 * Automatic category upgrade, as in the original system: an In-house patient whose programme
 * completion date has arrived becomes Out-house, and the change is recorded in upgrade history.
 * Runs for the current rehab (or one patient) and is safe to run repeatedly.
 */
class PatientUpgradeService
{
    public function processDue(?int $patientId = null): int
    {
        $today = now()->toDateString();
        $due = Admission::query()
            ->where('status', 'in_treatment')->where('category', 'in_house')
            ->whereNotNull('expected_discharge_date')->where('expected_discharge_date', '<=', $today)
            ->when($patientId, fn ($q) => $q->where('patient_id', $patientId))
            ->whereIn('id', Patient::query()->select('current_admission_id')->whereNotNull('current_admission_id'))
            ->pluck('id');

        $count = 0;
        foreach ($due as $admissionId) {
            $count += DB::transaction(function () use ($admissionId, $today) {
                $admission = Admission::query()->lockForUpdate()->find($admissionId);
                if (! $admission || $admission->status !== 'in_treatment' || $admission->category !== 'in_house'
                    || ! $admission->expected_discharge_date || $admission->expected_discharge_date->format('Y-m-d') > $today) {
                    return 0;
                }
                $admission->update(['category' => 'out_house']);
                PatientCategoryChange::query()->create([
                    'patient_id' => $admission->patient_id, 'admission_id' => $admission->id,
                    'from_category' => 'in_house', 'to_category' => 'out_house', 'source' => 'automatic',
                    'reason' => 'Programme duration completed on ' . $admission->expected_discharge_date->format('Y-m-d') . '.',
                    'changed_by' => null,
                ]);

                return 1;
            });
        }

        return $count;
    }
}
