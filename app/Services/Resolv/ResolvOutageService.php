<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvGroupedOutageJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use Carbon\CarbonInterface;

/**
 * Turns WatchTowerX outages into Resolv tickets: one ticket per outage, opened
 * on the first confirmed down alert. Reminders never open another. Outages that
 * begin within minutes of each other on one server share the first one's
 * ticket: each later one is noted on it instead of opening its own.
 */
class ResolvOutageService
{
    /** How close together outages on one server must begin to share a ticket. */
    private const GROUP_WINDOW_MINUTES = 2;

    /**
     * Called once per outage, when its first down alert goes out.
     */
    public function outageConfirmed(MonitoredSystem $system): ?ResolvOutageTicket
    {
        if (! is_feature_enabled('resolv_integration') || blank($system->resolv_application_slug)) {
            return null;
        }

        if ($system->resolvOutageTickets()->ongoing()->exists()) {
            return null;
        }

        $downAt = $system->last_downtime_at ?? now();
        $shared = $this->sharedOutage($system, $downAt);

        $ticket = $system->resolvOutageTickets()->create([
            'grouped_into_id' => $shared?->id,
            'application_slug' => $system->resolv_application_slug,
            'status' => ResolvOutageTicket::STATUS_PENDING,
            'down_at' => $downAt,
        ]);

        if ($shared === null) {
            OpenResolvOutageTicketJob::dispatch($ticket);
        } elseif ($shared->status === ResolvOutageTicket::STATUS_OPENED) {
            PostResolvGroupedOutageJob::dispatch($ticket);
        }
        // Otherwise the shared ticket is still opening; its job notes this outage once it is open.

        return $ticket;
    }

    /**
     * The ongoing outage, with its own ticket, of another system on the same
     * server that began within GROUP_WINDOW_MINUTES of $downAt: the earliest if
     * several. A ticket that failed to open is never shared.
     */
    private function sharedOutage(MonitoredSystem $system, CarbonInterface $downAt): ?ResolvOutageTicket
    {
        $neighbours = MonitoredSystem::query()
            ->sharingServerWith($system)
            ->whereKeyNot($system->id)
            ->pluck('id');

        if ($neighbours->isEmpty()) {
            return null;
        }

        return ResolvOutageTicket::query()
            ->whereIn('monitored_system_id', $neighbours)
            ->ongoing()
            ->whereNull('grouped_into_id')
            ->where('status', '!=', ResolvOutageTicket::STATUS_FAILED)
            ->whereBetween('down_at', [
                $downAt->copy()->subMinutes(self::GROUP_WINDOW_MINUTES),
                $downAt->copy()->addMinutes(self::GROUP_WINDOW_MINUTES),
            ])
            ->orderBy('down_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Called when a system that alerted down is back up. Runs whether or not the
     * integration is still on, so an outage opened earlier is always closed out
     * locally; the event itself is only posted while it is on.
     */
    public function outageRecovered(MonitoredSystem $system): void
    {
        $ticket = $system->resolvOutageTickets()->ongoing()->latest('id')->first();

        if ($ticket === null) {
            return;
        }

        $ticket->update(['recovered_at' => now()]);

        // Still opening: OpenResolvOutageTicketJob posts the recovery once it has a reference.
        if ($ticket->status === ResolvOutageTicket::STATUS_OPENED && is_feature_enabled('resolv_integration')) {
            PostResolvRecoveryEventJob::dispatch($ticket);
        }
    }
}
