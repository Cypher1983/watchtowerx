<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\IspOutageRecoveryEmail;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the recovery reply to an ISP outage email that IspRecoveryEmailService
 * claimed, to the same addresses. Never retried, so the ISP hears once; a
 * failure is kept in the row's error.
 */
class SendIspRecoveryEmailJob implements ShouldQueue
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
        $notification = IspNotification::with(['isp', 'sites'])->find($this->notificationId);

        if ($notification === null || $notification->message_id === null) {
            return;
        }

        try {
            Mail::to($notification->to_email)
                ->cc($notification->cc ?? [])
                ->send(new IspOutageRecoveryEmail($notification, $this->body($notification)));
        } catch (Throwable $e) {
            Log::warning('SendIspRecoveryEmailJob: send failed', ['notification' => $notification->id, 'error' => $e->getMessage()]);
            $notification->update(['error' => mb_substr('Recovery not sent: '.$e->getMessage(), 0, self::MAX_ERROR_LENGTH)]);
        }
    }

    private function body(IspNotification $notification): string
    {
        $lines = [
            'Hello '.$notification->isp->name.' support,',
            '',
            $notification->sites->count() === 1
                ? 'The outage we reported is over:'
                : 'The outage we reported is over for all '.$notification->sites->count().' services:',
            '',
        ];

        foreach ($notification->sites as $site) {
            $lines[] = $this->siteLine($site);
        }

        if ($notification->reference !== null) {
            array_push($lines, '', 'Your reference: '.$notification->reference);
        }

        array_push($lines, '', 'Thank you for your help.');

        return implode("\r\n", $lines);
    }

    private function siteLine(MonitoredSystem $site): string
    {
        $since = ($site->relationLoaded('pivot') ? $site->getRelation('pivot')?->getAttribute('outage_started_at') : null);
        $line = $site->name.': back up as of '.TimezoneService::formatForTelegram(now());

        if ($since !== null) {
            $line .= ', down '.Carbon::parse($since)->diffForHumans(now(), [
                'syntax' => CarbonInterface::DIFF_ABSOLUTE,
                'parts' => 2,
            ]);
        }

        return $line;
    }
}
