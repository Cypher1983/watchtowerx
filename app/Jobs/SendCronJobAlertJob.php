<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\CronJobAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\CronJobAlertService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * One combined alert per beacon for the cron jobs it reported that failed,
 * were interrupted or missed their schedule, and for those that recovered.
 */
class SendCronJobAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  list<int>  $cronJobIds  The jobs the beacon reported
     */
    public function __construct(
        private readonly MonitoredSystem $server,
        private readonly array $cronJobIds,
    ) {}

    public function handle(
        CronJobAlertService $alerts,
        TelegramService $telegram,
        AlertContactService $contacts,
        AlertChannelResolver $channels,
    ): void {
        if (! $this->server->is_active) {
            return;
        }

        $jobs = MonitoredSystemCronJob::where('monitored_system_id', $this->server->id)
            ->whereKey($this->cronJobIds)
            ->orderBy('name')
            ->get();

        // Claimed whether or not alerts go out, so the Ops Board timeline has every
        // change, and switching alerts back on does not replay old ones.
        ['problems' => $problems, 'recovered' => $recovered] = $alerts->claimChanges($jobs);

        if ($problems->isEmpty() && $recovered->isEmpty()) {
            return;
        }

        if (! $this->server->shouldSendBeaconAlerts()) {
            return;
        }

        $policy = app(AlertPolicy::class);
        $telegramEnabled = $policy->telegram($this->server);
        $emailEnabled = $policy->email($this->server);

        if (! $telegramEnabled && ! $emailEnabled) {
            return;
        }

        $problemLines = $problems
            ->map(fn (MonitoredSystemCronJob $job) => ['name' => $job->label(), 'description' => $alerts->describe($job)])
            ->values()
            ->all();
        $recoveredNames = $recovered->map(fn (MonitoredSystemCronJob $job): string => $job->label())->values()->all();

        if ($policy->telegramFor($this->server, TelegramAlertType::CronProblems)) {
            $this->sendTelegram($telegram, $channels, $problemLines, $recoveredNames);
        }

        if ($emailEnabled) {
            $this->sendEmail($contacts, $problemLines, $recoveredNames);
        }

        Alert::create([
            'system_id' => $this->server->id,
            'alert_type' => $problems->isEmpty() ? 'Info' : 'Warning',
            'message' => $this->summary($problems, $recovered, $alerts),
        ]);
    }

    /**
     * @param  Collection<int, MonitoredSystemCronJob>  $problems
     * @param  Collection<int, MonitoredSystemCronJob>  $recovered
     */
    private function summary(Collection $problems, Collection $recovered, CronJobAlertService $alerts): string
    {
        $parts = $problems->map(fn (MonitoredSystemCronJob $job) => "{$job->label()} {$alerts->describe($job)}");

        if ($recovered->isNotEmpty()) {
            $parts->push('recovered: '.$recovered->map(fn (MonitoredSystemCronJob $job): string => $job->label())->implode(', '));
        }

        return 'Cron jobs: '.$parts->implode('; ');
    }

    /**
     * @param  list<array{name: string, description: string}>  $problems
     * @param  list<string>  $recovered
     */
    private function sendTelegram(TelegramService $telegram, AlertChannelResolver $channels, array $problems, array $recovered): void
    {
        $title = $problems === [] ? '✅ *Cron Jobs Recovered*' : '⏰ *Cron Job Alert*';

        $message = ">──────────────────────\n>{$title}\n>──────────────────────\n\n".
            '*Server*: '.$telegram->escapeMarkdownV2($this->server->name)."\n";

        if ($problems !== []) {
            $message .= "*Needs attention:*\n".implode("\n", array_map(
                fn (array $p) => '• '.$telegram->escapeMarkdownV2($p['name']).': '.$telegram->escapeMarkdownV2($p['description']),
                $problems,
            ))."\n";
        }

        if ($recovered !== []) {
            $message .= "*Recovered:*\n".implode("\n", array_map(
                fn (string $name) => '• '.$telegram->escapeMarkdownV2($name),
                $recovered,
            ))."\n";
        }

        $message .= '*Reported At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $result = $telegram->sendMessageByConfig($channels->nameFor($this->server, TelegramAlertType::CronProblems), app(AlertPolicy::class)->tagged($this->server, $message, $telegram), silent: app(AlertPolicy::class)->silent($this->server));

        if (! $result['success']) {
            Log::error('SendCronJobAlertJob: Telegram send failed', [
                'server_id' => $this->server->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    /**
     * @param  list<array{name: string, description: string}>  $problems
     * @param  list<string>  $recovered
     */
    private function sendEmail(AlertContactService $contacts, array $problems, array $recovered): void
    {
        $recipients = $contacts->getRecipientsForSystem($this->server)->all();

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new CronJobAlert($this->server, $problems, $recovered));
        } catch (\Exception $e) {
            Log::error('SendCronJobAlertJob: email send failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
