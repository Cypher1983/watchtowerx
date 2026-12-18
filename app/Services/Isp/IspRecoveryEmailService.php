<?php

declare(strict_types=1);

namespace App\Services\Isp;

use App\Jobs\SendIspRecoveryEmailJob;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Tells an ISP that an outage it was emailed about is over, as a reply to
 * that email (In-Reply-To), once every site it covered is back up or has moved
 * on to a new outage. Once per email: the claim on recovery_sent_at is a
 * conditional update. Only for emails WatchTowerX sent itself, recently, and
 * while ISP outage emails are on.
 */
class IspRecoveryEmailService
{
    /** Older emails are not followed up: the ISP has long moved on. */
    private const MAX_AGE_DAYS = 7;

    /**
     * Queues every recovery now due.
     *
     * @return int The recoveries queued
     */
    public function sendDue(): int
    {
        if (! is_feature_enabled('isp_email_sending')) {
            return 0;
        }

        $queued = 0;

        IspNotification::with(['sites' => fn ($query) => $query->select(['monitored_systems.id', 'name', 'is_online', 'last_downtime_at', 'deleted_at'])])
            ->where('channel', IspNotification::CHANNEL_APP)
            ->where('status', IspNotification::STATUS_SENT)
            ->whereNotNull('message_id')
            ->whereNull('recovery_sent_at')
            ->where('created_at', '>=', now()->subDays(self::MAX_AGE_DAYS))
            ->orderBy('id')
            ->get()
            ->filter(fn (IspNotification $notification): bool => $this->isOver($notification))
            ->each(function (IspNotification $notification) use (&$queued): void {
                if ($this->claim($notification)) {
                    SendIspRecoveryEmailJob::dispatch($notification->id);
                    $queued++;
                }
            });

        return $queued;
    }

    /**
     * Whether every site the email covered is past the outage it reported.
     */
    public function isOver(IspNotification $notification): bool
    {
        return $notification->sites->isNotEmpty()
            && $notification->sites->every(fn (MonitoredSystem $site): bool => $site->trashed()
                || $site->is_online === true
                || ! $this->sameMoment($site->last_downtime_at, ($site->relationLoaded('pivot') ? $site->getRelation('pivot')?->getAttribute('outage_started_at') : null)));
    }

    private function sameMoment(mixed $current, mixed $reported): bool
    {
        if ($current === null || $reported === null) {
            return $current === $reported;
        }

        return $current->equalTo(Carbon::parse($reported));
    }

    private function claim(IspNotification $notification): bool
    {
        return IspNotification::whereKey($notification->id)
            ->where(fn (Builder $query) => $query->whereNull('recovery_sent_at'))
            ->update(['recovery_sent_at' => now()]) === 1;
    }
}
