<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\HealthHourRollupService;
use Illuminate\Console\Command;

/**
 * Summarises each system's finished hours of BeaconX reports that have no
 * summary yet. Idempotent, and catches up in steps after a pause or a deploy.
 */
class RollupHealthHours extends Command
{
    protected $signature = 'health:rollup-hours {--system= : Only this monitored system id}';

    protected $description = 'Roll up hourly health summaries from BeaconX reports';

    public function handle(HealthHourRollupService $rollups): int
    {
        $now = now();
        $hours = 0;
        $systems = MonitoredSystem::query()
            ->when($this->option('system'), fn ($query, $id) => $query->whereKey((int) $id))
            ->get();

        foreach ($systems as $system) {
            $hours += $rollups->rollupPending($system, $now);
        }

        $this->info("Rolled up {$hours} hours for {$systems->count()} systems.");

        return self::SUCCESS;
    }
}
