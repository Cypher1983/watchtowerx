<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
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
 * One down alert for several sites on the same server: a single Telegram
 * message listing every affected site. Each site still gets its own email (its
 * contacts differ) and its own alert history row.
 */
class SendServerDownAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     * @param  array<int, array<int, string>>  $recipientsBySite  site id => email recipients
     */
    public function __construct(
        private readonly Collection $sites,
        private readonly bool $isReminder,
        private readonly array $recipientsBySite,
        private readonly string $serverLabel,
    ) {}

    public function handle(TelegramService $telegram): void
    {
        // Re-fetched when the job runs: a site may have recovered or been deactivated
        // while the job waited in the queue.
        $down = $this->sites->filter(fn (MonitoredSystem $site) => $site->http_online === false && $site->is_active)->values();

        if ($down->isEmpty()) {
            Log::info('SendServerDownAlertJob skipped — every site recovered or is inactive', ['server' => $this->serverLabel]);

            return;
        }

        if ($down->count() === 1) {
            $site = $down->first();
            SendSiteDownAlertJob::dispatchSync($site, $this->isReminder, $this->recipientsBySite[$site->id] ?? []);

            return;
        }

        foreach ($down as $site) {
            $this->sendAlertEmail($this->recipientsBySite[$site->id] ?? [], new SiteDownAlert($site), $site->id);
        }

        $delivered = null; // null: Telegram notifications are off

        if (is_feature_enabled('send_monitored_site_notifications')) {
            $configName = $down->first()->telegramConfig?->name ?? 'support';
            $result = $telegram->sendMessageByConfig($configName, $this->message($telegram, $down));
            $delivered = $result['success'];

            if (! $delivered) {
                Log::error('SendServerDownAlertJob: Telegram send failed', [
                    'server' => $this->serverLabel,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }
        }

        foreach ($down as $site) {
            Alert::create([
                'system_id' => $site->id,
                'alert_type' => 'Critical',
                'message' => ($this->isReminder ? '[Reminder] ' : '')
                    ."Site down — consecutive failures: {$site->consecutive_failures}"
                    ." (one of {$down->count()} sites down on {$this->serverLabel})"
                    .($delivered === false ? ' [Telegram delivery failed]' : ''),
            ]);
        }
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $down
     */
    private function message(TelegramService $telegram, Collection $down): string
    {
        $title = $this->isReminder ? '⏰ *Server Still Down Reminder*' : '🚨 *Server Down Alert*';
        $e = fn (?string $value) => $telegram->escapeMarkdownV2((string) $value);

        $lines = $down->map(fn (MonitoredSystem $site) => '• *'.$e($site->name).'* — '.$e($site->url)
            .($site->last_error ? "\n   _".$e($site->last_error).'_' : ''));

        return ">──────────────────────\n>{$title}\n>──────────────────────\n\n"
            .'*'.$e("{$down->count()} sites on {$this->serverLabel} are down").'*'."\n\n"
            .$lines->implode("\n")."\n\n"
            .'*Checked*: '.$e(TimezoneService::formatForTelegram(now()))."\n\n"
            .'_Please investigate this server as soon as possible\\._';
    }
}
