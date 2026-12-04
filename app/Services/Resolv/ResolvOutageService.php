<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Jobs\OpenResolvOutageTicketJob;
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
}
