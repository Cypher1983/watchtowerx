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
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use App\Services\MonitoredSystemServices\TelegramIncidentThread;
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

    public function handle(TelegramService $telegram, AlertChannelResolver $channels, SiteAlertMessage $messages, TelegramIncidentThread $threads): void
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
        if (app(AlertPolicy::class)->telegramFor($down->first(), TelegramAlertType::Outages)) {
            $configName = $channels->nameFor($down->first(), TelegramAlertType::Outages);

            // A reminder replies to the sites' shared post when they have one;
            // otherwise the alert goes out whole and becomes the post of each.
            $replyTo = $this->isReminder ? $threads->sharedPostId($down, $configName) : null;
            $text = $replyTo !== null
                ? $messages->serverReminderReply($down, $this->serverLabel)
                : $messages->serverDown($down, $stillUp, $this->serverLabel, $this->isReminder);

            // A first down alert rings even in quiet hours; reminders do not.
            $result = $telegram->sendMessageByConfig(
                $configName,
                app(AlertPolicy::class)->tagged($down->first(), $text, $telegram),
                replyTo: $replyTo,
                silent: app(AlertPolicy::class)->silent($down->first(), critical: ! $this->isReminder),
            );
            $delivered = $result['success'];

            if ($replyTo === null) {
                $threads->startAll($down, $configName, $result);
            }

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
}
