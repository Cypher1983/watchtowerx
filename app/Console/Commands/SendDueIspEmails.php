<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Isp\IspAutoEmailService;
use Illuminate\Console\Command;

/**
 * Emails the ISPs set to automatic about outages that have lasted long enough
 * and look like theirs.
 */
class SendDueIspEmails extends Command
{
    protected $signature = 'isp-emails:send-due';

    protected $description = 'Email ISPs set to automatic about outages that look like theirs';

    public function handle(IspAutoEmailService $autoEmail): int
    {
        $this->info("{$autoEmail->sendDue()} ISP outage emails queued.");

        return self::SUCCESS;
    }
}
