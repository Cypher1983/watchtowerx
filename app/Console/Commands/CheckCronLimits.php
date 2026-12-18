<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MonitoredSystemServices\CronLimitService;
use Illuminate\Console\Command;

/**
 * Alerts the cron jobs that have not succeeded within their must-succeed
 * limit and the runs that took too long. Each change is alerted once.
 */
class CheckCronLimits extends Command
{
    protected $signature = 'cron:check-limits';

    protected $description = 'Alert cron jobs that missed their success limit or ran too long';

    public function handle(CronLimitService $limits): int
    {
        $systems = $limits->check(now());

        $this->info("Queued cron limit alerts for {$systems} systems.");

        return self::SUCCESS;
    }
}
