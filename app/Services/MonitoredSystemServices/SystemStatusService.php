<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;

/**
 * What Resolv may know about the systems linked to its applications: whether
 * each is up and since when, never where it runs (URL, IP, server, ISP).
 */
class SystemStatusService
{
    public const STATE_UP = 'up';

    public const STATE_DOWN = 'down';

    public const STATE_MAINTENANCE = 'maintenance';

    public const STATE_UNKNOWN = 'unknown';

    /**
     * @param  list<string>  $applications  Resolv application slugs; empty means every linked system
     * @return list<array<string, mixed>>
     */
    public function forApplications(array $applications = []): array
    {
        return MonitoredSystem::query()
            ->where('is_active', true)
            ->whereNotNull('resolv_application_slug')
            ->when($applications !== [], fn ($query) => $query->whereIn('resolv_application_slug', $applications))
            ->orderBy('resolv_application_slug')
            ->orderBy('name')
            ->get()
            ->map(fn (MonitoredSystem $system): array => $this->row($system))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(MonitoredSystem $system): array
    {
        $state = $this->state($system);

        return [
            'application' => $system->resolv_application_slug,
            'name' => $system->name,
            'state' => $state,
            'down_since' => $state === self::STATE_DOWN ? $system->last_downtime_at?->toIso8601String() : null,
            'acknowledged' => $state === self::STATE_DOWN && $system->isOutageAcknowledged(),
            'in_maintenance' => $system->isInMaintenance(),
            'http_online' => $system->http_online,
            'beacon_online' => $system->beacon_online,
            'last_checked_at' => $system->last_checked_at?->toIso8601String(),
            'uptime_30d' => $system->uptime_30d !== null ? (float) $system->uptime_30d : null,
        ];
    }

    private function state(MonitoredSystem $system): string
    {
        if ($system->isInMaintenance()) {
            return self::STATE_MAINTENANCE;
        }

        if ($system->last_checked_at === null && $system->last_beacon_at === null) {
            return self::STATE_UNKNOWN;
        }

        return $system->is_online === false ? self::STATE_DOWN : self::STATE_UP;
    }
}
