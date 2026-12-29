<?php

namespace App\Console\Commands;

use App\Models\Rehab;
use App\Services\PatientUpgradeService;
use App\Support\CurrentRehab;
use Illuminate\Console\Command;

/** Daily: move In-house patients who finished their programme to Out-house, for every active rehab. */
class ProcessPatientUpgrades extends Command
{
    protected $signature = 'patients:process-upgrades';
    protected $description = 'Automatically upgrade In-house patients whose programme has completed to Out-house';

    public function handle(CurrentRehab $current, PatientUpgradeService $upgrades): int
    {
        $total = 0;
        foreach (Rehab::query()->where('status', 'active')->get() as $rehab) {
            $total += $current->runAs($rehab, fn () => $upgrades->processDue());
        }
        $this->info("Automatically upgraded {$total} patient(s).");

        return self::SUCCESS;
    }
}
