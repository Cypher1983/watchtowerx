<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Watches WatchTowerX itself. The scheduler records a beat every minute and
 * queues a job that records the queue's beat (and pings an outside dead-man
 * check, when one is set). A stale beat means nothing is checked or alerted;
 * only the outside check can say so about the scheduler or the whole server.
 */
class SelfHealthService
{
    /** A beat older than this is stale: the scheduler beats every minute. */
    public const STALE_MINUTES = 5;

    private const SCHEDULER_KEY = 'self-health:scheduler';

    private const QUEUE_KEY = 'self-health:queue';

    private const PING_TIMEOUT_SECONDS = 10;

    public function recordScheduler(): void
    {
        Cache::forever(self::SCHEDULER_KEY, now()->toIso8601String());
    }

    public function recordQueue(): void
    {
        Cache::forever(self::QUEUE_KEY, now()->toIso8601String());
    }

    /**
     * Tells the outside dead-man check that the scheduler and the queue both
     * work. Off unless HEARTBEAT_PING_URL is set; only https is pinged.
     */
    public function ping(): void
    {
        $url = config('services.heartbeat.ping_url');

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            return;
        }

        try {
            Http::timeout(self::PING_TIMEOUT_SECONDS)->get($url);
        } catch (\Throwable $e) {
            Log::warning('Self-health ping failed: '.$e->getMessage());
        }
    }

    /**
     * What Settings and the health endpoint show.
     *
     * @return array{ok: bool, scheduler: array{ok: bool, last_at: ?string}, queue: array{ok: bool, last_at: ?string}, pending_jobs: ?int, failed_jobs: ?int, ping_configured: bool}
     */
    public function report(): array
    {
        $scheduler = $this->beat(self::SCHEDULER_KEY);
        $queue = $this->beat(self::QUEUE_KEY);

        return [
            'ok' => $scheduler['ok'] && $queue['ok'],
            'scheduler' => $scheduler,
            'queue' => $queue,
            'pending_jobs' => $this->pendingJobs(),
            'failed_jobs' => $this->failedJobs(),
            'ping_configured' => is_string(config('services.heartbeat.ping_url')) && str_starts_with((string) config('services.heartbeat.ping_url'), 'https://'),
        ];
    }

    /**
     * @return array{ok: bool, last_at: ?string}
     */
    private function beat(string $key): array
    {
        $last = $this->lastAt($key);

        return [
            'ok' => $last !== null && $last->gte(now()->subMinutes(self::STALE_MINUTES)),
            'last_at' => $last?->toIso8601String(),
        ];
    }

    private function lastAt(string $key): ?Carbon
    {
        $value = Cache::get($key);

        return is_string($value) ? Carbon::parse($value) : null;
    }

    private function pendingJobs(): ?int
    {
        try {
            return Queue::size();
        } catch (\Throwable) {
            return null;
        }
    }

    private function failedJobs(): ?int
    {
        try {
            return count(app(FailedJobProviderInterface::class)->ids());
        } catch (\Throwable) {
            return null;
        }
    }
}
