<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteUpAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\ScreenshotService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendSiteUpAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    public function __construct(
        private readonly MonitoredSystem $site,
        private readonly float $responseTime,
        private readonly int $statusCode,
        private readonly array $recipients,
    ) {}

    public function handle(TelegramService $telegram, ScreenshotService $screenshots, AlertChannelResolver $channels): void
    {
        $this->sendAlertEmail($this->recipients, new SiteUpAlert($this->site), $this->site);

        if (! app(AlertPolicy::class)->telegram($this->site)) {
            $this->recordAlert(null);

            return;
        }

        $message = ">──────────────────────\n>✅ *Site Back Online*\n>──────────────────────\n\n".
            "*Site Details:*\n".
            '*Site Name*: '.$telegram->escapeMarkdownV2($this->site->name)."\n".
            '*URL*: '.$telegram->escapeMarkdownV2($this->site->url)."\n".
            '*ISP*: '.$telegram->escapeMarkdownV2($this->site->isp?->name ?? 'N/A')."\n".
            '*Checked At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()))."\n".
            '*Response Time*: '.$telegram->escapeMarkdownV2((string) round($this->responseTime, 2))." ms\n".
            '*Status Code*: '.$telegram->escapeMarkdownV2((string) $this->statusCode)."\n".
            '*Overall Status*: '.$telegram->escapeMarkdownV2($this->site->overallStatusSummary())."\n\n".
            ($this->site->is_online
                ? '_No further action required\\._'
                : '_This signal recovered, but the system is still down\\._');

        $telegramConfigName = $channels->nameFor($this->site);

        $result = $telegram->sendMessageByConfig($telegramConfigName, app(AlertPolicy::class)->tagged($this->site, $message, $telegram));

        $delivered = $result['success'];

        if (! $delivered) {
            Log::error('SendSiteUpAlertJob: Telegram send failed', [
                'site_id' => $this->site->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }

        $this->recordAlert($delivered);

        $screenshotPath = $screenshots->capture($this->site->url);

        if ($screenshotPath) {
            $telegram->sendPhotoByConfig($telegramConfigName, $screenshotPath);
            @unlink($screenshotPath);
        }
    }

    /**
     * Recorded whether or not Telegram is on, so email-only setups keep alert history.
     * $telegramDelivered is null when Telegram notifications are off.
     */
    private function recordAlert(?bool $telegramDelivered): void
    {
        Alert::create([
            'system_id' => $this->site->id,
            'alert_type' => 'Info',
            'message' => "Site back online — response {$this->responseTime}ms HTTP {$this->statusCode}".
                ($telegramDelivered === false ? ' [Telegram delivery failed]' : ''),
        ]);
    }
}
