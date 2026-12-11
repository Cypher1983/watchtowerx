<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Packages\AdvisorySyncService;
use Illuminate\Console\Command;

/**
 * Refreshes the Packagist security advisories of the packages sites report.
 */
class SyncAdvisories extends Command
{
    protected $signature = 'advisories:sync';

    protected $description = 'Refresh the security advisories of the Composer packages sites have installed';

    public function handle(AdvisorySyncService $advisories): int
    {
        $result = $advisories->sync();

        $this->info("{$result['packages']} packages checked, {$result['advisories']} advisories stored.");

        if ($result['failed_batches'] > 0) {
            $this->error("{$result['failed_batches']} batches could not be fetched; kept their stored advisories.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
