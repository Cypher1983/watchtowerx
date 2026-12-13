<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Concerns\SendsAlertEmail;
use App\Mail\SiteUpAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use App\Services\ScreenshotService;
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

    public function handle(TelegramService $telegram, ScreenshotService $screenshots, AlertChannelResolver $channels, SiteAlertMessage $messages): void
    {
        $this->sendAlertEmail($this->recipients, new SiteUpAlert($this->site), $this->site);

        if (! app(AlertPolicy::class)->telegram($this->site)) {
            $this->recordAlert(null);

            return;
        }

        $message = app(AlertPolicy::class)->tagged($this->site, $messages->up($this->site, $this->responseTime, $this->statusCode), $telegram);
        $telegramConfigName = $channels->nameFor($this->site);

        // The site answers again, so its screenshot comes quickly: one post, the
        // photo carrying the alert as its caption. Without one (or with a caption
        // too long for Telegram) the alert goes as text.
        $screenshotPath = $screenshots->capture($this->site->url);
        $asCaption = $screenshotPath !== null && mb_strlen($message) <= TelegramService::MAX_CAPTION_LENGTH;

        $result = $asCaption
            ? $telegram->sendPhotoByConfig($telegramConfigName, $screenshotPath, caption: $message)
            : $telegram->sendMessageByConfig($telegramConfigName, $message);

        $delivered = $result['success'];

        if (! $delivered) {
            Log::error('SendSiteUpAlertJob: Telegram send failed', [
                'site_id' => $this->site->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }

        $this->recordAlert($delivered);

        if ($screenshotPath !== null) {
            if (! $asCaption) {
                $telegram->sendPhotoByConfig($telegramConfigName, $screenshotPath);
            }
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
