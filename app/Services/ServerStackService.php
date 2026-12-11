<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use App\Models\Server;

/**
 * The tech stack the BeaconX agents on a server's systems report (read-only,
 * shown next to the stack recorded on the server itself).
 */
class ServerStackService
{
    /** Recent snapshots searched for one that actually reports versions. */
    private const SNAPSHOTS_SEARCHED = 5;

    /**
     * @return list<array{system_id: int, system: string, php: ?string, laravel: ?string, database: ?string, cache: ?string, beaconx: ?string, seen_at: ?string}>
     */
    public function reportedStacks(Server $server): array
    {
        return $server->monitoredSystems()
            ->where('enable_beaconx_monitoring', true)
            ->orderBy('name')
            ->get()
            ->map(fn (MonitoredSystem $system) => $this->stackOf($system))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array{system_id: int, system: string, php: ?string, laravel: ?string, database: ?string, cache: ?string, beaconx: ?string, seen_at: ?string}|null
     */
    private function stackOf(MonitoredSystem $system): ?array
    {
        // The newest snapshot can be empty (an agent reporting no runtime); use the
        // newest one that has versions.
        $snapshot = $system->agentSnapshots()
            ->latest('last_seen_at')
            ->limit(self::SNAPSHOTS_SEARCHED)
            ->get()
            ->first(fn (MonitoredSystemAgentSnapshot $snapshot) => ! empty($snapshot->facts['runtime']));

        if ($snapshot === null) {
            return null;
        }

        $facts = $snapshot->facts;

        return [
            'system_id' => $system->id,
            'system' => $system->name,
            'php' => $facts['runtime']['php'] ?? null,
            'laravel' => $facts['runtime']['laravel'] ?? null,
            'database' => $facts['database']['driver'] ?? null,
            'cache' => $facts['cache']['driver'] ?? null,
            'beaconx' => $facts['beaconx_version'] ?? null,
            'seen_at' => $snapshot->last_seen_at->toIso8601String(),
        ];
    }
}
