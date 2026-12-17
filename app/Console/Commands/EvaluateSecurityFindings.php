<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Security\SecurityFindingAlertService;
use App\Services\Security\SecurityFindingService;
use Illuminate\Console\Command;

/**
 * Runs every security finding source, records what it found and queues an
 * alert for new high and critical findings.
 */
class EvaluateSecurityFindings extends Command
{
    protected $signature = 'security:evaluate';

    protected $description = 'Look for security problems on every site and server and record them as findings';

    public function handle(SecurityFindingService $findings, SecurityFindingAlertService $alerts): int
    {
        $totals = $findings->evaluate();
        $alerted = $alerts->queueNew();

        $this->info("{$totals['opened']} findings opened, {$totals['reopened']} reopened, {$totals['resolved']} resolved, {$alerted} alerted.");

        if ($totals['failed'] !== []) {
            $this->warn('Sources that failed: '.implode(', ', $totals['failed']).'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
