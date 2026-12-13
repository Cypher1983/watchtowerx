<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MonitoredSystemServices\MaintenanceScheduleService;
use Illuminate\Console\Command;

/**
 * Opens the recurring maintenance windows that are due.
 */
class ApplyMaintenanceSchedules extends Command
{
    protected $signature = 'maintenance:apply';

    protected $description = 'Open the recurring maintenance windows that are due';

    public function handle(MaintenanceScheduleService $schedules): int
    {
        $this->info("{$schedules->applyDue()} maintenance windows opened.");

        return self::SUCCESS;
    }
}
