<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * One silence alert for several apps on the same server whose beacons stopped
 * in the same heartbeat check: a single Telegram message listing them. Each app
 * still gets its own email (its contacts differ) and its own alert history row.
 */
class SendServerBeaconSilentAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  Collection<int, MonitoredSystem>  $systems
     * @param  array<int, array<int, string>>  $recipientsBySystem  system id => email recipients
     * @param  array<int, int>  $missesBySystem  system id => missed heartbeat checks
     */
    public function __construct(
        private readonly Collection $systems,
        private readonly bool $isReminder,
        private readonly array $recipientsBySystem,
        private readonly array $missesBySystem,
        private readonly string $serverLabel,
    ) {}

    public function handle(TelegramService $telegram, AlertChannelResolver $channels): void
    {
        // Re-fetched when the job runs: an agent may have reported again, or the
        // app was deactivated, while the job waited in the queue.
        $silent = $this->systems->filter(fn (MonitoredSystem $system) => $system->beacon_online === false && $system->is_active)->values();

        if ($silent->isEmpty()) {
            Log::info('SendServerBeaconSilentAlertJob skipped — every beacon recovered or is inactive', ['server' => $this->serverLabel]);

            return;
        }

        if ($silent->count() === 1) {
            $system = $silent->first();
            SendBeaconSilentAlertJob::dispatchSync($system, $this->isReminder, $this->recipientsBySystem[$system->id] ?? [], $this->missesBySystem[$system->id] ?? 0);

            return;
        }

        foreach ($silent as $system) {
            $this->sendAlertEmail($this->recipientsBySystem[$system->id] ?? [], new SiteDownAlert($system), $system);
        }

        // The server itself is silent only when none of its apps is still reporting.
        $stillReporting = MonitoredSystem::query()
            ->where('server_id', $silent->first()->server_id)
            ->where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->whereKeyNot($silent->modelKeys())
            ->where('beacon_online', true)
            ->count();

        $delivered = null; // null: Telegram notifications are off

        // The apps share an environment: alerts are grouped by it.
        if (app(AlertPolicy::class)->telegramFor($silent->first(), TelegramAlertType::BeaconSilent)) {
            $result = $telegram->sendMessageByConfig($channels->nameFor($silent->first(), TelegramAlertType::BeaconSilent), app(AlertPolicy::class)->tagged($silent->first(), $this->message($telegram, $silent, $stillReporting), $telegram), silent: app(AlertPolicy::class)->silent($silent->first()));
            $delivered = $result['success'];

            if (! $delivered) {
                Log::error('SendServerBeaconSilentAlertJob: Telegram send failed', [
                    'server' => $this->serverLabel,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }
        }

        $context = $stillReporting === 0
            ? "every beacon on {$this->serverLabel} silent"
            : "{$silent->count()} beacons silent on {$this->serverLabel}; {$stillReporting} still reporting";

        foreach ($silent as $system) {
            $misses = $this->missesBySystem[$system->id] ?? 0;

            Alert::create([
                'system_id' => $system->id,
                'alert_type' => 'Critical',
                'message' => ($this->isReminder ? '[Reminder] ' : '')
                    ."Beacon silent — {$misses} missed heartbeat checks ({$context})"
                    .($delivered === false ? ' [Telegram delivery failed]' : ''),
            ]);
        }
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $silent
     * @param  int  $stillReporting  other apps on the server whose beacon still reports
     */
    private function message(TelegramService $telegram, Collection $silent, int $stillReporting): string
    {
        $subject = $stillReporting === 0 ? 'Server' : 'Beacons';
        $title = $this->isReminder ? "⏰ *{$subject} Still Silent — Reminder*" : "📡 *{$subject} Silent*";
        $summary = $stillReporting === 0
            ? "Every app on {$this->serverLabel} has stopped reporting"
            : "{$silent->count()} apps on {$this->serverLabel} have stopped reporting, {$stillReporting} still report";
        $e = fn (?string $value) => $telegram->escapeMarkdownV2((string) $value);

        $lines = $silent->map(fn (MonitoredSystem $system) => '• *'.$e($system->name).'* — last beacon '
            .$e($system->last_beacon_at ? TimezoneService::formatForTelegram($system->last_beacon_at) : 'never'));

        return ">──────────────────────\n>{$title}\n>──────────────────────\n\n"
            .'*'.$e($summary).'*'."\n\n"
            .$lines->implode("\n")."\n\n"
            .'*Checked*: '.$e(TimezoneService::formatForTelegram(now()))."\n\n"
            .'_'.$e($stillReporting === 0 ? 'The server may be down: please investigate it as soon as possible.' : 'The BeaconX agents of these apps have stopped reporting.').'_';
    }
}
