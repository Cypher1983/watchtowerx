<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\CronJobSuccessService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * One quiet Telegram message per beacon for the successful runs of the jobs
 * that asked to be announced (notify on success). Not an alert: no email and
 * no alert row. Claimed whether or not it goes out, so switching Telegram
 * back on does not replay old successes.
 */
class SendCronJobSuccessJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    private const MS_PER_SECOND = 1000;

    private const SECONDS_PER_MINUTE = 60;

    /**
     * @param  list<int>  $cronJobIds  The jobs the beacon reported
     */
    public function __construct(
        private readonly MonitoredSystem $system,
        private readonly array $cronJobIds,
    ) {}

    public function handle(
        CronJobSuccessService $successes,
        TelegramService $telegram,
        AlertChannelResolver $channels,
        AlertPolicy $policy,
    ): void {
        if (! $this->system->is_active) {
            return;
        }

        $jobs = MonitoredSystemCronJob::where('monitored_system_id', $this->system->id)
            ->whereKey($this->cronJobIds)
            ->orderBy('name')
            ->get();

        $succeeded = $successes->claim($jobs, now());

        if ($succeeded->isEmpty() || ! $this->system->shouldSendBeaconAlerts() || ! $policy->telegramFor($this->system, TelegramAlertType::CronSuccesses)) {
            return;
        }

        $result = $telegram->sendMessageByConfig(
            $channels->nameFor($this->system, TelegramAlertType::CronSuccesses),
            $policy->tagged($this->system, $this->message($succeeded, $telegram), $telegram),
            silent: true,
        );

        if (! $result['success']) {
            Log::error('SendCronJobSuccessJob: Telegram send failed', [
                'system_id' => $this->system->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    /**
     * @param  Collection<int, MonitoredSystemCronJob>  $succeeded
     */
    private function message(Collection $succeeded, TelegramService $telegram): string
    {
        $lines = $succeeded->map(function (MonitoredSystemCronJob $job) use ($telegram): string {
            $took = $job->duration_ms !== null ? ' · took '.$this->duration($job->duration_ms) : '';

            return '• '.$telegram->escapeMarkdownV2($job->label().$took);
        });

        return '✅ *'.$telegram->escapeMarkdownV2($this->system->name.': '.($succeeded->count() === 1 ? 'cron job succeeded' : 'cron jobs succeeded'))."*\n".
            $lines->implode("\n")."\n".
            $telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));
    }

    private function duration(int $ms): string
    {
        $seconds = intdiv($ms, self::MS_PER_SECOND);

        if ($seconds < self::SECONDS_PER_MINUTE) {
            return "{$seconds} s";
        }

        $minutes = intdiv($seconds, self::SECONDS_PER_MINUTE);

        return $minutes < self::SECONDS_PER_MINUTE
            ? "{$minutes} min"
            : sprintf('%d h %02d min', intdiv($minutes, self::SECONDS_PER_MINUTE), $minutes % self::SECONDS_PER_MINUTE);
    }
}
