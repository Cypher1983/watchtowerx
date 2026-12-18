<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Isp\IspAutoEmailService;
use App\Services\Isp\IspRecoveryEmailService;
use Illuminate\Console\Command;

/**
 * Emails the ISPs set to automatic about outages that have lasted long enough
 * and look like theirs, and tells ISPs that were emailed when their outage is over.
 */
class SendDueIspEmails extends Command
{
    protected $signature = 'isp-emails:send-due';

    protected $description = 'Email ISPs about outages that look like theirs, and about recoveries';

    public function handle(IspAutoEmailService $autoEmail, IspRecoveryEmailService $recoveries): int
    {
        $this->info("{$autoEmail->sendDue()} ISP outage emails queued.");
        $this->info("{$recoveries->sendDue()} ISP recovery emails queued.");

        return self::SUCCESS;
    }
}
