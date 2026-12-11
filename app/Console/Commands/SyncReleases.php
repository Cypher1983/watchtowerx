<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Releases\EndOfLifeSyncService;
use Illuminate\Console\Command;

/**
 * Refreshes the release lines that reported PHP and Laravel versions are rated against.
 */
class SyncReleases extends Command
{
    protected $signature = 'releases:sync';

    protected $description = 'Refresh the latest versions and end-of-life dates of PHP and Laravel';

    public function handle(EndOfLifeSyncService $endOfLife): int
    {
        $failed = false;

        foreach ($endOfLife->sync() as $product => $count) {
            $count === null ? $this->error("{$product}: could not be fetched; kept the stored lines.") : $this->info("{$product}: {$count} release lines.");
            $failed = $failed || $count === null;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
