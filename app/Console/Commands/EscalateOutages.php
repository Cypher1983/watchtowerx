<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MonitoredSystemServices\EscalationService;
use Illuminate\Console\Command;

/**
 * Pages the people on call about outages left unacknowledged past their
 * environment's limit.
 */
class EscalateOutages extends Command
{
    protected $signature = 'alerts:escalate';

    protected $description = 'Page the people on call about outages nobody has acknowledged in time';

    public function handle(EscalationService $escalation): int
    {
        $this->info("{$escalation->escalateDue()} outages escalated.");

        return self::SUCCESS;
    }
}
