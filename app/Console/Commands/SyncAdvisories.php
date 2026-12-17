<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Packages\AdvisorySyncService;
use App\Services\Packages\NpmAdvisorySyncService;
use Illuminate\Console\Command;

/**
 * Refreshes the security advisories of the packages sites report: Composer
 * packages from Packagist, npm packages from OSV.dev.
 */
class SyncAdvisories extends Command
{
    protected $signature = 'advisories:sync';

    protected $description = 'Refresh the security advisories of the Composer and npm packages sites have installed';

    public function handle(AdvisorySyncService $composer, NpmAdvisorySyncService $npm): int
    {
        $failed = 0;

        foreach (['Composer' => $composer->sync(), 'npm' => $npm->sync()] as $kind => $result) {
            $this->info("{$kind}: {$result['packages']} packages checked, {$result['advisories']} advisories stored.");
            $failed += $result['failed_batches'];
        }

        if ($failed > 0) {
            $this->error("{$failed} batches could not be fetched; kept their stored advisories.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
