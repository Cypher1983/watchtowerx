<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendDailyDigestJob;
use Illuminate\Console\Command;

/**
 * Queues the daily digest: the last 24 hours of outages, what is down now,
 * certificates and domains expiring soon and cron jobs needing attention.
 */
class SendDailyDigest extends Command
{
    protected $signature = 'digest:send';

    protected $description = 'Send the daily digest to the monitoring channel and the users who asked for it';

    public function handle(): int
    {
        SendDailyDigestJob::dispatch();

        $this->info('Daily digest queued.');

        return self::SUCCESS;
    }
}
