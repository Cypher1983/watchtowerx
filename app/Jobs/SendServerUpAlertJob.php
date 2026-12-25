<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteUpAlert;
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
 * One recovery alert for several sites on the same server: a single Telegram
 * message listing every site back online. Each site still gets its own email
 * and alert history row.
 */
class SendServerUpAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     * @param  array<int, array{response_time: float, status_code: int}>  $checks  site id => the successful check
     * @param  array<int, array<int, string>>  $recipientsBySite  site id => email recipients
     */
    public function __construct(
        private readonly Collection $sites,
        private readonly array $checks,
        private readonly array $recipientsBySite,
        private readonly string $serverLabel,
    ) {}

    public function handle(TelegramService $telegram, AlertChannelResolver $channels, SiteAlertMessage $messages, TelegramIncidentThread $threads): void
    {
        // Re-fetched when the job runs: a site may have gone down again meanwhile.
        $up = $this->sites->filter(fn (MonitoredSystem $site) => $site->http_online === true && $site->is_active)->values();

        if ($up->isEmpty()) {
            Log::info('SendServerUpAlertJob skipped — no site is still up', ['server' => $this->serverLabel]);

            return;
        }

        if ($up->count() === 1) {
            $site = $up->first();
            $check = $this->check($site);
            SendSiteUpAlertJob::dispatchSync($site, $check['response_time'], $check['status_code'], $this->recipientsBySite[$site->id] ?? []);

            return;
        }

        foreach ($up as $site) {
            $this->sendAlertEmail($this->recipientsBySite[$site->id] ?? [], new SiteUpAlert($site), $site);
        }

        // The server has only fully recovered once none of its sites is still down.
        $stillDown = MonitoredSystem::sharingServerWith($up->first())
            ->whereKeyNot($up->modelKeys())
            ->where('http_online', false)
            ->orderBy('name')
            ->pluck('name');

        $delivered = null; // null: Telegram notifications are off

        // The sites share an environment: alerts are grouped by it.
        if (app(AlertPolicy::class)->telegramFor($up->first(), TelegramAlertType::Outages)) {
            $configName = $channels->nameFor($up->first(), TelegramAlertType::Outages);

            // The recovery answers the sites' shared post, and each site's post
            // is edited to say it is back.
            $recoveries = $up
                ->map(fn (MonitoredSystem $site) => [$threads->openPost($site, $configName), $site])
                ->filter(fn (array $recovery) => $recovery[0] !== null)
                ->values()
                ->all();

            $result = $telegram->sendMessageByConfig(
                $configName,
                app(AlertPolicy::class)->tagged($up->first(), $messages->serverUp($up, $this->checks, $stillDown, $this->serverLabel), $telegram),
                replyTo: $threads->sharedPostId($up, $configName),
                silent: app(AlertPolicy::class)->silent($up->first()),
            );
            $delivered = $result['success'];

            $threads->recoverAll($recoveries);

            if (! $delivered) {
                Log::error('SendServerUpAlertJob: Telegram send failed', [
                    'server' => $this->serverLabel,
                    'error' => $result['error'] ?? 'Unknown error',
                ]);
            }
        }

        $context = $stillDown->isEmpty()
            ? "all sites on {$this->serverLabel} back online"
            : "one of {$up->count()} sites back on {$this->serverLabel}; {$stillDown->count()} still down";

        foreach ($up as $site) {
            $check = $this->check($site);
            Alert::create([
                'system_id' => $site->id,
                'alert_type' => 'Info',
                'message' => "Site back online — response {$check['response_time']}ms HTTP {$check['status_code']} ({$context})"
                    .($delivered === false ? ' [Telegram delivery failed]' : ''),
            ]);
        }
    }

    /**
     * @return array{response_time: float, status_code: int}
     */
    private function check(MonitoredSystem $site): array
    {
        return $this->checks[$site->id] ?? ['response_time' => 0.0, 'status_code' => 200];
    }
}
