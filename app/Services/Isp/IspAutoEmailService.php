<?php

declare(strict_types=1);

namespace App\Services\Isp;

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\IspCauseHint;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Emails the ISPs set to automatic about outages that look like theirs, without
 * anyone pressing Send. A site qualifies once it has been down for the ISP's
 * wait, while ISP outage emails are on, its environment allows it
 * (Settings › Alerts by environment), no maintenance window suppresses its
 * alerts and the cause hint says connectivity. Sites of one ISP on one server
 * share an email; each site is emailed once per outage, as for a manual send.
 */
class IspAutoEmailService
{
    public function __construct(
        private readonly IspOutageEmailService $outageEmail,
        private readonly IspCauseHint $causeHint,
        private readonly AlertPolicy $policy,
    ) {}

    /**
     * Queues every email now due.
     *
     * @return int The emails queued
     */
    public function sendDue(): int
    {
        if (! is_feature_enabled('isp_email_sending')) {
            return 0;
        }

        $queued = 0;

        $due = MonitoredSystem::with(['isp', 'server'])
            ->where('is_active', true)
            ->where('is_online', false)
            ->whereNotNull('last_downtime_at')
            ->whereHas('isp', fn (Builder $query) => $query->where('outage_email_policy', Isp::EMAIL_POLICY_AUTO))
            ->orderBy('id')
            ->get()
            ->filter(fn (MonitoredSystem $site): bool => $this->isDue($site));

        // One email per ISP and server; sites without a server go alone.
        foreach ($due->groupBy(fn (MonitoredSystem $site): string => $site->isp_id.'-'.($site->server_id ?? 'site'.$site->id)) as $group) {
            $notification = $this->outageEmail->queueSendFor($group->first()->isp, new Collection($group->all()), null);

            if ($notification?->wasRecentlyCreated) {
                $queued++;
            }
        }

        return $queued;
    }

    public function isDue(MonitoredSystem $site): bool
    {
        $isp = $site->isp;

        if ($isp === null
            || $isp->outage_email_policy !== Isp::EMAIL_POLICY_AUTO
            || $site->is_online !== false
            || $site->last_downtime_at === null
            || ($site->isInMaintenance() && $site->maintenance_suppress_alerts)
            || ! $this->policy->ispEmail($site)
            || $this->causeHint->kindFor($site) !== IspCauseHint::CONNECTIVITY) {
            return false;
        }

        $wait = $isp->outage_email_after_minutes ?? Isp::DEFAULT_EMAIL_AFTER_MINUTES;

        return $site->last_downtime_at->lessThanOrEqualTo(now()->subMinutes($wait))
            && $this->outageEmail->sentFor($site) === null;
    }
}
