<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Security\Scan\SiteSecurityScanService;
use Illuminate\Console\Command;

/**
 * Scans the https endpoint of every active site and keeps what it negotiates.
 */
class ScanSiteSecurity extends Command
{
    protected $signature = 'security:scan';

    protected $description = 'Scan the TLS setup of every active https site';

    public function handle(SiteSecurityScanService $scans): int
    {
        $totals = $scans->scanAll();

        $this->info("{$totals['sites']} sites scanned, {$totals['failed']} could not be reached.");

        return self::SUCCESS;
    }
}
