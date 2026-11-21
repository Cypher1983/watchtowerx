<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Illuminate\Support\Facades\Log;

class UptimeCalculationService
{
    /**
     * Update uptime cache for all active monitored systems
     */
    public function updateAllUptimeCache(): void
    {
        $systems = MonitoredSystem::where('is_active', true)->get();

        foreach ($systems as $system) {
            try {
                $system->updateUptimeCache();
                Log::info("Updated uptime cache for system: {$system->name}");
            } catch (\Exception $e) {
                Log::error("Failed to update uptime cache for system {$system->name}: " . $e->getMessage());
            }
        }
    }

    /**
     * Update uptime cache for a specific system
     */
    public function updateSystemUptimeCache(MonitoredSystem $system): void
    {
        try {
            $system->updateUptimeCache();
            Log::info("Updated uptime cache for system: {$system->name}");
        } catch (\Exception $e) {
            Log::error("Failed to update uptime cache for system {$system->name}: " . $e->getMessage());
        }
    }

    /**
     * Get uptime statistics for all systems
     */
    public function getUptimeStatistics(): array
    {
        $systems = MonitoredSystem::where('is_active', true)->get();

        $stats = [
            'total_systems' => $systems->count(),
            'online_systems' => $systems->where('is_online', true)->count(),
            'average_uptime' => $systems->whereNotNull('uptime_30d')->avg('uptime_30d'),
            'systems_above_99' => $systems->where('uptime_30d', '>=', 99)->count(),
            'systems_above_95' => $systems->where('uptime_30d', '>=', 95)->count(),
            'systems_below_95' => $systems->where('uptime_30d', '<', 95)->count(),
        ];

        return $stats;
    }
}
