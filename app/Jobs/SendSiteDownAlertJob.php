<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\ScreenshotService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendSiteDownAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsAlertEmail, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    public function __construct(
        private readonly MonitoredSystem $site,
        private readonly bool $isReminder,
        private readonly array $recipients,
    ) {}

    public function handle(
        TelegramService $telegram,
        ScreenshotService $screenshots,
        AlertChannelResolver $channels,
        IspOutageEmailService $outageEmail,
    ): void {
        // The model is re-fetched when the job runs; after queue delay the site may
        // already be back up (or deactivated), and a "down" alert would be false.
        if ($this->site->http_online !== false || ! $this->site->is_active) {
            Log::info('SendSiteDownAlertJob skipped — site recovered or inactive before the alert ran', [
                'site_id' => $this->site->id,
            ]);

            return;
        }

        $this->sendAlertEmail($this->recipients, new SiteDownAlert($this->site), $this->site);

        if (! app(AlertPolicy::class)->telegram($this->site)) {
            $this->recordAlert(null);

            return;
        }

        $lastError = $this->site->errors()->latest('occurred_at')->first();

        $message = $this->isReminder
            ? ">──────────────────────\n>⏰ *Site Still Down Reminder*\n>──────────────────────\n\n"
            : ">──────────────────────\n>🚨 *Site Down Alert*\n>──────────────────────\n\n";

        $message .= "*Site Details:*\n".
            '*Site Name*: '.$telegram->escapeMarkdownV2($this->site->name)."\n".
            '*URL*: '.$telegram->escapeMarkdownV2($this->site->url)."\n".
            '*ISP*: '.$telegram->escapeMarkdownV2($this->site->isp?->name ?? 'N/A')."\n".
            '*Last Checked*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()))."\n".
            '*Last Downtime*: '.$telegram->escapeMarkdownV2(optional($this->site->last_downtime_at)->diffForHumans())."\n".
            '*Consecutive Failures*: '.$telegram->escapeMarkdownV2((string) $this->site->consecutive_failures)."\n".
            '*Overall Status*: '.$telegram->escapeMarkdownV2($this->site->overallStatusSummary());

        if ($lastError) {
            $message .= "\n\n".
                '>*Last Error*: '.$telegram->escapeMarkdownV2($lastError->error_message)."\n".
                '>*Error Type*: '.$telegram->escapeMarkdownV2($lastError->error_type)."\n".
                '>*Error Code*: '.$telegram->escapeMarkdownV2($lastError->error_code)."\n".
                '>*Error Time*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram($lastError->occurred_at));
        }

        $message .= "\n\n_Please investigate this issue as soon as possible\\._";

        $ispEmailLink = $outageEmail->linkFor($this->site);

        if ($ispEmailLink !== null) {
            // Inside a MarkdownV2 link target only ")" and "\" need escaping.
            $target = str_replace(['\\', ')'], ['\\\\', '\\)'], $ispEmailLink);

            $message .= "\n\n[".$telegram->escapeMarkdownV2('📧 Email '.$this->site->isp->name.' about this outage')."]({$target})";
        }

        $telegramConfigName = $channels->nameFor($this->site);

        $result = $telegram->sendMessageByConfig($telegramConfigName, app(AlertPolicy::class)->tagged($this->site, $message, $telegram));

        $delivered = $result['success'];

        if (! $delivered) {
            Log::error('SendSiteDownAlertJob: Telegram send failed', [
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
            'alert_type' => 'Critical',
            'message' => ($this->isReminder ? '[Reminder] ' : '').
                "Site down — consecutive failures: {$this->site->consecutive_failures}".
                ($telegramDelivered === false ? ' [Telegram delivery failed]' : ''),
        ]);
    }
}
