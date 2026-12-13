<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\SystemServices\SelfHealthService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Proves the queue worker runs: queued by the scheduler every minute, it
 * records the queue's beat and pings the outside dead-man check. Unique, so a
 * stopped worker does not come back to a pile of them.
 */
class RecordQueueHeartbeatJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    /** A lost lock frees itself after this long. */
    public int $uniqueFor = SelfHealthService::STALE_MINUTES * 60;

    public function handle(SelfHealthService $health): void
    {
        $health->recordQueue();
        $health->ping();
    }
}
