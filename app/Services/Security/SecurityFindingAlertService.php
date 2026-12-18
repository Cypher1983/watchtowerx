<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Jobs\SendSecurityFindingAlertJob;
use App\Models\SecurityFinding;
use App\Services\Security\Sources\OsUpdatesSource;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hands open high and critical findings (and ALSO_ALERTED ones) nobody was told about yet to Telegram,
 * once each: alerted_at marks a finding as handled, and a finding that resolves
 * and comes back gets it cleared again (SecurityFindingService::sync()).
 *
 * While security_alerts is off, the findings are only marked as seen. That is
 * the baseline: turning alerts on sends what opens from then on, never the
 * findings already open.
 */
class SecurityFindingAlertService
{
    /** Findings at least this severe are alerted. */
    public const MIN_SEVERITY = 'high';

    /**
     * Less severe findings alerted anyway, as [source, fingerprint]: a host
     * waiting for a reboot to finish its updates is worth one message.
     */
    public const ALSO_ALERTED = [
        ['os_updates', OsUpdatesSource::REBOOT_FINGERPRINT],
    ];

    /**
     * Claims the findings to alert and queues one message for them.
     *
     * @return int how many findings were queued (0 while alerts are off)
     */
    public function queueNew(): int
    {
        $claimed = $this->claim();

        if ($claimed === [] || ! is_feature_enabled('security_alerts')) {
            return 0;
        }

        SendSecurityFindingAlertJob::dispatch($claimed);

        return count($claimed);
    }

    /**
     * Stamps each unalerted open finding at or above MIN_SEVERITY, or in
     * ALSO_ALERTED, with a
     * conditional update, so two runs never claim the same finding.
     *
     * @return list<int> the ids claimed
     */
    private function claim(): array
    {
        $now = now();

        return SecurityFinding::query()
            ->open()
            ->where(function (Builder $query): void {
                $query->atLeast(self::MIN_SEVERITY);

                foreach (self::ALSO_ALERTED as [$source, $fingerprint]) {
                    $query->orWhere(fn (Builder $also) => $also->where('source', $source)->where('fingerprint', $fingerprint));
                }
            })
            ->whereNull('alerted_at')
            ->pluck('id')
            ->filter(fn (int $id) => SecurityFinding::whereKey($id)->whereNull('alerted_at')->update(['alerted_at' => $now]) === 1)
            ->values()
            ->all();
    }
}
