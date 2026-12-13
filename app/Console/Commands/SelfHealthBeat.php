<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RecordQueueHeartbeatJob;
use App\Services\SystemServices\SelfHealthService;
use Illuminate\Console\Command;

/**
 * Every minute from the scheduler: records that the scheduler runs, queues
 * the queue's heartbeat.
 */
class SelfHealthBeat extends Command
{
    protected $signature = 'self-health:beat';

    protected $description = 'Record the scheduler and queue heartbeats';

    public function handle(SelfHealthService $health): int
    {
        $health->recordScheduler();
        RecordQueueHeartbeatJob::dispatch();

        return self::SUCCESS;
    }
}
