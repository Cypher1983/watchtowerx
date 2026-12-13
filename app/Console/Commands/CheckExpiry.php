<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Expiry\ExpiryCheckService;
use Illuminate\Console\Command;

/**
 * Checks when active sites' TLS certificates and domain registrations expire,
 * and queues a warning as each threshold is crossed.
 */
class CheckExpiry extends Command
{
    protected $signature = 'expiry:check';

    protected $description = 'Check TLS certificate and domain expiry dates and warn before they lapse';

    public function handle(ExpiryCheckService $expiry): int
    {
        $result = $expiry->checkAll();

        $this->info("{$result['sites']} sites checked, {$result['warnings']} warnings queued.");

        return self::SUCCESS;
    }
}
