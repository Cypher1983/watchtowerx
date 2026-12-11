<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;

/**
 * Opens and closes a system's maintenance window on demand, e.g. around a
 * deploy. A window already running is extended rather than replaced, so a
 * longer window set by hand is never cut short by a deploy starting.
 */
class MaintenanceWindowService
{
    public function start(MonitoredSystem $system, int $minutes, bool $suppressStatusFlips): MonitoredSystem
    {
        $endsAt = now()->addMinutes($minutes);
        $running = $system->isInMaintenance();

        $system->update([
            'maintenance_starts_at' => $running ? $system->maintenance_starts_at : now(),
            'maintenance_ends_at' => $running && $system->maintenance_ends_at->gt($endsAt) ? $system->maintenance_ends_at : $endsAt,
            'maintenance_suppress_alerts' => true,
            'maintenance_suppress_status_flips' => $suppressStatusFlips || ($running && $system->maintenance_suppress_status_flips),
        ]);

        return $system;
    }

    /**
     * Ends a running window now. A window scheduled for later is left alone.
     */
    public function end(MonitoredSystem $system): MonitoredSystem
    {
        if ($system->isInMaintenance()) {
            $system->update(['maintenance_ends_at' => now()]);
        }

        return $system;
    }
}
