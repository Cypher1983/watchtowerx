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
use App\Services\ScreenshotService;
use App\Services\TelegramAlertButtons;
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
        SiteAlertMessage $messages,
        TelegramIncidentThread $threads,
        TelegramAlertButtons $buttons,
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

        if (! app(AlertPolicy::class)->telegramFor($this->site, TelegramAlertType::Outages)) {
            $this->recordAlert(null);

            return;
        }

        $lastError = $this->site->errors()->latest('occurred_at')->first();
        $telegramConfigName = $channels->nameFor($this->site, TelegramAlertType::Outages);

        // A reminder replies to the outage's post when there is one; otherwise
        // the alert goes out whole and becomes the post.
        $post = $this->isReminder ? $threads->openPost($this->site, $telegramConfigName) : null;
        // The first down alert rings even in quiet hours; reminders and the
        // screenshot do not.
        $silent = app(AlertPolicy::class)->silent($this->site);

        if ($post !== null) {
            $result = $telegram->sendMessageByConfig(
                $telegramConfigName,
                app(AlertPolicy::class)->tagged($this->site, $messages->reminderReply($this->site, $lastError), $telegram),
                replyTo: $post->telegram_message_id,
                silent: $silent,
            );
        } else {
            $message = $messages->down($this->site, $this->isReminder, $lastError);
            $result = $telegram->sendMessageByConfig(
                $telegramConfigName,
                app(AlertPolicy::class)->tagged($this->site, $message, $telegram),
                replyMarkup: $buttons->forSite($this->site, $telegramConfigName),
                silent: app(AlertPolicy::class)->silent($this->site, critical: ! $this->isReminder),
            );
            $threads->start($this->site, $telegramConfigName, $result);
        }

        $delivered = $result['success'];

        if (! $delivered) {
            Log::error('SendSiteDownAlertJob: Telegram send failed', [
                'site_id' => $this->site->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }

        $this->recordAlert($delivered);

        $screenshotPath = $screenshots->capture($this->site->url);

        // Sent after the alert rather than under it: a down site often keeps the
        // screenshot waiting until it times out, and the alert must not wait.
        if ($screenshotPath) {
            $replyTo = $result['response']['result']['message_id'] ?? null;
            $telegram->sendPhotoByConfig($telegramConfigName, $screenshotPath, replyTo: is_int($replyTo) ? $replyTo : null, silent: $silent);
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
