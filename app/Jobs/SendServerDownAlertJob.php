<?php

declare(strict_types=1);

namespace App\Jobs;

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

    public function handle(TelegramService $telegram, AlertChannelResolver $channels): void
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
            $this->sendAlertEmail($this->recipientsBySite[$site->id] ?? [], new SiteDownAlert($site), $site);
        }

        // The server itself is only down when none of its sites is responding.
        $stillUp = MonitoredSystem::sharingServerWith($down->first())
            ->whereKeyNot($down->modelKeys())
            ->where('http_online', true)
            ->count();

        $delivered = null; // null: Telegram notifications are off

        // The sites share an environment: alerts are grouped by it.
        if (app(AlertPolicy::class)->telegram($down->first())) {
            $configName = $channels->nameFor($down->first());
            $result = $telegram->sendMessageByConfig($configName, app(AlertPolicy::class)->tagged($down->first(), $this->message($telegram, $down, $stillUp), $telegram));
            $delivered = $result['success'];

            if (! $delivered) {
                Log::error('SendServerDownAlertJob: Telegram send failed', [
                    'server' => $this->serverLabel,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }
        }

        $context = $stillUp === 0
            ? "all sites on {$this->serverLabel} down"
            : "one of {$down->count()} sites down on {$this->serverLabel}; {$stillUp} still up";

        foreach ($down as $site) {
            Alert::create([
                'system_id' => $site->id,
                'alert_type' => 'Critical',
                'message' => ($this->isReminder ? '[Reminder] ' : '')
                    ."Site down — consecutive failures: {$site->consecutive_failures} ({$context})"
                    .($delivered === false ? ' [Telegram delivery failed]' : ''),
            ]);
        }
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $down
     * @param  int  $stillUp  other sites on the server that are still responding
     */
    private function message(TelegramService $telegram, Collection $down, int $stillUp): string
    {
        $subject = $stillUp === 0 ? 'Server' : 'Sites';
        $title = $this->isReminder ? "⏰ *{$subject} Still Down Reminder*" : "🚨 *{$subject} Down Alert*";
        $summary = $stillUp === 0
            ? "All sites on {$this->serverLabel} are down"
            : "{$down->count()} sites on {$this->serverLabel} are down, {$stillUp} still up";
        $e = fn (?string $value) => $telegram->escapeMarkdownV2((string) $value);

        $lines = $down->map(fn (MonitoredSystem $site) => '• *'.$e($site->name).'* — '.$e($site->url)
            .($site->last_error ? "\n   _".$e($site->last_error).'_' : ''));

        return ">──────────────────────\n>{$title}\n>──────────────────────\n\n"
            .'*'.$e($summary).'*'."\n\n"
            .$lines->implode("\n")."\n\n"
            .'*Checked*: '.$e(TimezoneService::formatForTelegram(now()))."\n\n"
            .'_'.$e($stillUp === 0 ? 'Please investigate this server as soon as possible.' : 'Please investigate these sites as soon as possible.').'_';
    }
}
