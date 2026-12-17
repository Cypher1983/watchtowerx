<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\IspOutageEmail;
use App\Models\IspNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one queued outage email to an ISP and records what happened on its
 * isp_notifications row: sent with the message id, or failed with the error.
 * Never retried on its own, so an ISP is never emailed twice for one press.
 */
class SendIspOutageEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    /** As the isp_notifications.error column allows. */
    private const MAX_ERROR_LENGTH = 500;

    public function __construct(
        public readonly int $notificationId,
    ) {}

    public function handle(): void
    {
        // Claimed with a conditional update, so a job run twice sends once.
        $claimed = IspNotification::whereKey($this->notificationId)
            ->where('status', IspNotification::STATUS_QUEUED)
            ->update(['status' => IspNotification::STATUS_SENDING]);

        if ($claimed === 0) {
            return;
        }

        $notification = IspNotification::findOrFail($this->notificationId);

        if (! is_feature_enabled('isp_email_sending')) {
            $this->markFailed($notification, 'Not sent: ISP email sending was turned off in Settings.');

            return;
        }

        try {
            $sent = Mail::to($notification->to_email)
                ->cc($notification->cc ?? [])
                ->send(new IspOutageEmail($notification));
        } catch (Throwable $e) {
            Log::warning('SendIspOutageEmailJob: send failed', ['notification' => $notification->id, 'error' => $e->getMessage()]);
            $this->markFailed($notification, $e->getMessage());

            return;
        }

        $notification->update([
            'status' => IspNotification::STATUS_SENT,
            'message_id' => $sent?->getMessageId(),
        ]);
    }

    private function markFailed(IspNotification $notification, string $error): void
    {
        $notification->update([
            'status' => IspNotification::STATUS_FAILED,
            'error' => mb_substr($error, 0, self::MAX_ERROR_LENGTH),
        ]);
    }
}
