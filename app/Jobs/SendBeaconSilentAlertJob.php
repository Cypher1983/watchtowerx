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
use App\Services\SystemServices\PublicAddressGuard;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Alert for beacon-monitored servers that stop reporting.
 *
 * Deliberately separate from SendSiteDownAlertJob to avoid showing stale HTTP
 * error data (last cURL error, error type, DNS failures) that are irrelevant
 * when the issue is a silent beacon agent, not an HTTP probe failure.
 *
 * When http_checks_enabled=true the job performs a quick HTTP probe and
 * includes the result so the operator knows whether the web service is still
 * accessible or whether both the agent and the site are down.
 */
class SendBeaconSilentAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [30, 60, 120];

    private const HTTP_PROBE_TIMEOUT = 10;

    public function __construct(
        private readonly MonitoredSystem $server,
        private readonly bool $isReminder,
        private readonly array $recipients,
        private readonly int $missedChecks = 0,
    ) {}

    public function handle(TelegramService $telegram, AlertChannelResolver $channels): void
    {
        // The model is re-fetched when the job runs; after queue delay the agent may
        // already have reported again (or the system was deactivated).
        if ($this->server->beacon_online !== false || ! $this->server->is_active) {
            Log::info('SendBeaconSilentAlertJob skipped — beacon recovered or system inactive before the alert ran', [
                'server_id' => $this->server->id,
            ]);

            return;
        }

        $this->sendAlertEmail($this->recipients, new SiteDownAlert($this->server), $this->server);

        if (! app(AlertPolicy::class)->telegramFor($this->server, TelegramAlertType::BeaconSilent)) {
            $this->recordAlert(null);

            return;
        }

        $httpStatus = $this->probeHttp();

        $header = $this->isReminder
            ? ">──────────────────────\n>⏰ *Beacon Still Silent — Reminder*\n>──────────────────────\n\n"
            : ">──────────────────────\n>📡 *Beacon Agent Silent*\n>──────────────────────\n\n";

        $silentSince = $this->server->last_beacon_at
            ? $telegram->escapeMarkdownV2($this->server->last_beacon_at->diffForHumans())
            : $telegram->escapeMarkdownV2('never recorded');

        $message = $header.
            "*Server Details:*\n".
            '*Server Name*: '.$telegram->escapeMarkdownV2($this->server->name)."\n".
            '*ISP*: '.$telegram->escapeMarkdownV2($this->server->isp?->name ?? 'N/A')."\n".
            '*Last Beacon*: '.$telegram->escapeMarkdownV2(
                $this->server->last_beacon_at
                    ? TimezoneService::formatForTelegram($this->server->last_beacon_at)
                    : 'Never'
            )."\n".
            '*Silent Since*: '.$silentSince."\n".
            '*Missed Heartbeat Checks*: '.$telegram->escapeMarkdownV2((string) $this->missedChecks).'
'.
            '*Overall Status*: '.$telegram->escapeMarkdownV2($this->server->overallStatusSummary());

        if ($httpStatus !== null) {
            $message .= "\n*Web Service*: ".$telegram->escapeMarkdownV2($httpStatus);
        }

        $message .= "\n\n_The BeaconX agent on this server has stopped reporting\\._";

        $telegramConfigName = $channels->nameFor($this->server, TelegramAlertType::BeaconSilent);

        $result = $telegram->sendMessageByConfig($telegramConfigName, app(AlertPolicy::class)->tagged($this->server, $message, $telegram), silent: app(AlertPolicy::class)->silent($this->server));

        $delivered = $result['success'];

        if (! $delivered) {
            Log::error('SendBeaconSilentAlertJob: Telegram send failed', [
                'server_id' => $this->server->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }

        $this->recordAlert($delivered, $httpStatus);
    }

    /**
     * Quick HTTP probe run inside the job (not during the cron command) so it
     * doesn't block CheckHeartbeats. Returns a human-readable status string, or
     * null when the server has no URL or http_checks_enabled=false.
     */
    private function probeHttp(): ?string
    {
        if (! $this->server->http_checks_enabled || empty($this->server->url)) {
            return null;
        }

        // Same SSRF guard and TLS policy as the URL monitor.
        if (! app(PublicAddressGuard::class)->isPublicUrl($this->server->url)) {
            return '⛔ Not probed (URL does not resolve to a public address)';
        }

        try {
            $response = Http::timeout(self::HTTP_PROBE_TIMEOUT)
                ->when(! ($this->server->verify_ssl ?? true), fn ($http) => $http->withoutVerifying())
                ->get($this->server->url);

            $code = $response->status();

            return $code >= 200 && $code < 400
                ? "✅ Accessible (HTTP {$code})"
                : "⚠️ Returned HTTP {$code}";
        } catch (\Throwable $e) {
            return '❌ Not reachable ('.class_basename($e).')';
        }
    }

    /**
     * Recorded whether or not Telegram is on, so email-only setups keep alert history.
     * $telegramDelivered is null when Telegram notifications are off.
     */
    private function recordAlert(?bool $telegramDelivered, ?string $httpStatus = null): void
    {
        Alert::create([
            'system_id' => $this->server->id,
            'alert_type' => 'Critical',
            'message' => ($this->isReminder ? '[Reminder] ' : '').
                "Beacon silent — {$this->missedChecks} missed heartbeat checks".
                ($httpStatus !== null ? " | HTTP: {$httpStatus}" : '').
                ($telegramDelivered === false ? ' [Telegram delivery failed]' : ''),
        ]);
    }
}
