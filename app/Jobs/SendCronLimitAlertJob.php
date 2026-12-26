<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\CronJobAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * One combined alert for a system's cron jobs that cron:check-limits found
 * late (no success within their limit) or running too long, and for those
 * that succeeded again. The changes were claimed before this was queued.
 */
class SendCronLimitAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  list<array{name: string, description: string}>  $problems
     * @param  list<string>  $recovered
     */
    public function __construct(
        private readonly MonitoredSystem $server,
        private readonly array $problems,
        private readonly array $recovered,
    ) {}

    public function handle(
        TelegramService $telegram,
        AlertContactService $contacts,
        AlertChannelResolver $channels,
        AlertPolicy $policy,
    ): void {
        if (! $this->server->is_active || ! $this->server->shouldSendBeaconAlerts()) {
            return;
        }

        $telegramEnabled = $policy->telegram($this->server);
        $emailEnabled = $policy->email($this->server);

        if (! $telegramEnabled && ! $emailEnabled) {
            return;
        }

        if ($policy->telegramFor($this->server, TelegramAlertType::CronProblems)) {
            $this->sendTelegram($telegram, $channels, $policy);
        }

        if ($emailEnabled) {
            $this->sendEmail($contacts);
        }

        Alert::create([
            'system_id' => $this->server->id,
            'alert_type' => $this->problems === [] ? 'Info' : 'Warning',
            'message' => $this->summary(),
        ]);
    }

    private function summary(): string
    {
        $parts = array_map(fn (array $p): string => "{$p['name']} {$p['description']}", $this->problems);

        if ($this->recovered !== []) {
            $parts[] = 'succeeded again: '.implode(', ', $this->recovered);
        }

        return 'Cron jobs: '.implode('; ', $parts);
    }

    private function sendTelegram(TelegramService $telegram, AlertChannelResolver $channels, AlertPolicy $policy): void
    {
        $title = $this->problems === [] ? '✅ *Cron Jobs Recovered*' : '⏰ *Cron Job Alert*';

        $message = ">──────────────────────\n>{$title}\n>──────────────────────\n\n".
            '*Server*: '.$telegram->escapeMarkdownV2($this->server->name)."\n";

        if ($this->problems !== []) {
            $message .= "*Needs attention:*\n".implode("\n", array_map(
                fn (array $p) => '• '.$telegram->escapeMarkdownV2($p['name']).': '.$telegram->escapeMarkdownV2($p['description']),
                $this->problems,
            ))."\n";
        }

        if ($this->recovered !== []) {
            $message .= "*Succeeded again:*\n".implode("\n", array_map(
                fn (string $name) => '• '.$telegram->escapeMarkdownV2($name),
                $this->recovered,
            ))."\n";
        }

        $message .= '*Checked At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $result = $telegram->sendMessageByConfig($channels->nameFor($this->server, TelegramAlertType::CronProblems), $policy->tagged($this->server, $message, $telegram), silent: $policy->silent($this->server));

        if (! $result['success']) {
            Log::error('SendCronLimitAlertJob: Telegram send failed', [
                'server_id' => $this->server->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    private function sendEmail(AlertContactService $contacts): void
    {
        $recipients = $contacts->getRecipientsForSystem($this->server)->all();

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new CronJobAlert($this->server, $this->problems, $this->recovered));
        } catch (\Exception $e) {
            Log::error('SendCronLimitAlertJob: email send failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
