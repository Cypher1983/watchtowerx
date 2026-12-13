<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Security\SecurityFindingService;
use Illuminate\Console\Command;

/**
 * Runs every security finding source and records what it found.
 */
class EvaluateSecurityFindings extends Command
{
    protected $signature = 'security:evaluate';

    protected $description = 'Look for security problems on every site and server and record them as findings';

    public function handle(SecurityFindingService $findings): int
    {
        $totals = $findings->evaluate();

        $this->info("{$totals['opened']} findings opened, {$totals['reopened']} reopened, {$totals['resolved']} resolved.");

        if ($totals['failed'] !== []) {
            $this->warn('Sources that failed: '.implode(', ', $totals['failed']).'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
