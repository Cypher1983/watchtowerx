<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\DailyDigest;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\Digest\DailyDigestMessage;
use App\Services\Digest\DailyDigestService;
use App\Services\TelegramAlertRouter;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the daily digest: to its Telegram channel (Settings), without a
 * sound (it is news, not an alarm), and by email to the active users who asked for
 * it and may see the sites.
 */
class SendDailyDigestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function handle(DailyDigestService $digests, DailyDigestMessage $messages, TelegramService $telegram, TelegramAlertRouter $router): void
    {
        $digest = $digests->build();

        if (is_feature_enabled('send_monitored_site_notifications')) {
            $this->sendTelegram($messages->telegram($digest), $telegram, $router);
        }

        if (is_feature_enabled('send_monitored_site_email')) {
            $this->sendEmail(new DailyDigest($digest));
        }
    }

    private function sendTelegram(string $message, TelegramService $telegram, TelegramAlertRouter $router): void
    {
        $channel = $router->channelFor(TelegramAlertType::DailyDigest);

        if ($channel === null) {
            return;
        }

        $result = $telegram->sendMessageByConfig($channel, $message, disableLinkPreview: true, silent: true);

        if (! $result['success']) {
            Log::error('SendDailyDigestJob: Telegram send failed', ['error' => $result['error'] ?? 'Unknown error']);
        }
    }

    private function sendEmail(DailyDigest $mail): void
    {
        User::active()
            ->where('daily_digest', true)
            ->whereNotNull('email')
            ->get()
            ->filter(fn (User $user) => $user->can('viewAny', MonitoredSystem::class))
            ->each(function (User $user) use ($mail): void {
                try {
                    Mail::to($user->email)->send(clone $mail);
                } catch (\Exception $e) {
                    Log::warning('SendDailyDigestJob: email failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
                }
            });
    }
}
