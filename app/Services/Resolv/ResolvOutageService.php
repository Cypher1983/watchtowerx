<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;

/**
 * Turns WatchTowerX outages into Resolv tickets: one ticket per outage, opened
 * on the first confirmed down alert. Reminders never open another.
 */
class ResolvOutageService
{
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

        $ticket = $system->resolvOutageTickets()->create([
            'application_slug' => $system->resolv_application_slug,
            'status' => ResolvOutageTicket::STATUS_PENDING,
            'down_at' => $system->last_downtime_at ?? now(),
        ]);

        OpenResolvOutageTicketJob::dispatch($ticket);

        return $ticket;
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
