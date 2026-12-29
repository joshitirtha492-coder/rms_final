<?php

namespace App\Services;

use App\Models\Sequence;
use App\Support\CurrentRehab;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, race-safe numbers per rehab. Every number includes the rehab code, so it is unique platform-wide:
 *   staff ATR-ST-0001, patient ATR-100001.
 * Must be called inside the surrounding DB transaction so a failed save does not burn a number.
 */
class NumberingService
{
    public function __construct(private CurrentRehab $current, private SettingsService $settings) {}

    public function next(string $name, string $period = '', int $start = 1): int
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Numbers must be allocated inside a transaction.');
        }
        $row = Sequence::query()->where('name', $name)->where('period', $period)->lockForUpdate()->first();
        if (! $row) {
            Sequence::query()->insertOrIgnore([
                'rehab_id' => $this->current->id(), 'name' => $name, 'period' => $period, 'next_value' => $start,
            ]);
            $row = Sequence::query()->where('name', $name)->where('period', $period)->lockForUpdate()->firstOrFail();
        }
        $value = max((int) $row->next_value, $start);
        $row->next_value = $value + 1;
        $row->save();

        return $value;
    }

    private function code(): string
    {
        return $this->current->require()->code;
    }

    public function staffCode(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->settings->get('staff_id_prefix', 'ST'))) ?: 'ST';
        $start = max(1, (int) $this->settings->get('staff_id_start', '1'));

        return sprintf('%s-%s-%04d', $this->code(), $prefix, $this->next('staff', '', $start));
    }

    public function patientCode(): string
    {
        $start = max(1, (int) $this->settings->get('patient_code_start', '100001'));

        return sprintf('%s-%06d', $this->code(), $this->next('patient', '', $start));
    }

}
