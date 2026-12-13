<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use App\Models\TelegramConfig;
use App\Services\TelegramService;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/**
 * Watches WatchTowerX itself. The scheduler records a beat every minute and
 * queues a job that records the queue's beat (and pings an outside dead-man
 * check, when one is set). A stale beat means nothing is checked or alerted:
 * the scheduler can still say so about the queue; only the outside check can
 * say so about the scheduler or the whole server.
 */
class SelfHealthService
{
    /** A beat older than this is stale: the scheduler beats every minute. */
    public const STALE_MINUTES = 5;

    private const SCHEDULER_KEY = 'self-health:scheduler';

    private const QUEUE_KEY = 'self-health:queue';

    /** Set while a stuck-queue alert stands, so it is sent once and recovered once. */
    private const QUEUE_ALERTED_KEY = 'self-health:queue-alerted';

    private const PING_TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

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
     * Run by the scheduler: alerts the monitoring channel once when the queue
     * stops taking jobs, and once when it is back. Sent directly, not queued:
     * the queue is what is broken. A queue that never beat is not alerted
     * (a fresh install has not started its worker yet).
     */
    public function checkQueue(): void
    {
        $last = $this->lastAt(self::QUEUE_KEY);

        if ($last === null) {
            return;
        }

        $stale = $last->lt(now()->subMinutes(self::STALE_MINUTES));
        $alerted = Cache::has(self::QUEUE_ALERTED_KEY);

        if ($stale === $alerted) {
            return;
        }

        $sent = $this->notify($stale
            ? '🚨 *'.$this->telegram->escapeMarkdownV2('WatchTowerX: the queue has stopped').'*'."\n"
                .$this->telegram->escapeMarkdownV2('No queued job has run since '.TimezoneService::toAppTimezone($last->copy(), 'j M H:i T').'. Alerts, screenshots and emails wait until the queue worker runs again.')
            : '✅ *'.$this->telegram->escapeMarkdownV2('WatchTowerX: the queue is running again').'*');

        if (! $sent) {
            return;
        }

        $stale ? Cache::forever(self::QUEUE_ALERTED_KEY, true) : Cache::forget(self::QUEUE_ALERTED_KEY);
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

    /** True when the alert went out, or there is nowhere to send it. */
    private function notify(string $message): bool
    {
        if (! is_feature_enabled('send_monitored_site_notifications')) {
            return true;
        }

        $channelId = ConfigService::get('monitoring_telegram_config_id');
        $channel = $channelId === null ? null : TelegramConfig::active()->whereKey($channelId)->value('name');

        if ($channel === null) {
            return true;
        }

        return $this->telegram->sendMessageByConfig($channel, $message)['success'];
    }
}
