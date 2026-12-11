<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProductRelease;
use App\Services\Releases\BeaconXReleaseSyncService;
use App\Services\Releases\EndOfLifeSyncService;
use Illuminate\Console\Command;

/**
 * Refreshes the release lines that reported PHP, Laravel, BeaconX, database, cache and OS versions are rated against.
 */
class SyncReleases extends Command
{
    protected $signature = 'releases:sync';

    protected $description = 'Refresh the latest versions and end-of-life dates of PHP, Laravel, BeaconX, databases, Redis and operating systems';

    public function handle(EndOfLifeSyncService $endOfLife, BeaconXReleaseSyncService $beaconX): int
    {
        $counts = [...$endOfLife->sync(), ProductRelease::PRODUCT_BEACONX => $beaconX->sync()];

        foreach ($counts as $product => $count) {
            $count === null ? $this->error("{$product}: could not be fetched; kept the stored lines.") : $this->info("{$product}: {$count} release lines.");
        }

        return in_array(null, $counts, true) ? self::FAILURE : self::SUCCESS;
    }
}
