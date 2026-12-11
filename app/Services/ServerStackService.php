<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use App\Models\ProductRelease;
use App\Models\Server;
use App\Services\Releases\VersionStatusService;

/**
 * The tech stack the BeaconX agents on a server's systems report (read-only,
 * shown next to the stack recorded on the server itself).
 */
class ServerStackService
{
    /** Recent snapshots searched for one that actually reports versions. */
    private const SNAPSHOTS_SEARCHED = 5;

    public function __construct(private readonly VersionStatusService $versions) {}

    /**
     * @return list<array{system_id: int, system: string, php: ?string, laravel: ?string, database: ?string, cache: ?string, cache_version: ?string, database_version: ?string, beaconx: ?string, ratings: array<string, array<string, mixed>|null>, seen_at: ?string}>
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
     * @return array{system_id: int, system: string, php: ?string, laravel: ?string, database: ?string, cache: ?string, cache_version: ?string, database_version: ?string, beaconx: ?string, ratings: array<string, array<string, mixed>|null>, seen_at: ?string}|null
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
        $php = $facts['runtime']['php'] ?? null;
        $laravel = $facts['runtime']['laravel'] ?? null;
        $beaconx = $facts['beaconx_version'] ?? null;

        return [
            'system_id' => $system->id,
            'system' => $system->name,
            'php' => $php,
            'laravel' => $laravel,
            'database' => $facts['database']['driver'] ?? null,
            'cache' => $facts['cache']['driver'] ?? null,
            // The Redis server version (BeaconX 9.2+); null for other cache drivers.
            'cache_version' => $facts['cache']['server_version'] ?? null,
            // The database server's version as it reports it (BeaconX 9.2+).
            'database_version' => $facts['database']['server_version'] ?? null,
            'beaconx' => $beaconx,
            // How each version compares with its release line (current, outdated, end of life…).
            'ratings' => [
                'php' => $this->versions->rate(ProductRelease::PRODUCT_PHP, $php),
                'laravel' => $this->versions->rate(ProductRelease::PRODUCT_LARAVEL, $laravel),
                'beaconx' => $this->versions->rate(ProductRelease::PRODUCT_BEACONX, $beaconx),
                'database' => $this->versions->rateDatabase($facts['database']['driver'] ?? null, $facts['database']['server_version'] ?? null),
                'cache' => $this->versions->rateCache($facts['cache']['driver'] ?? null, $facts['cache']['server_version'] ?? null),
            ],
            'seen_at' => $snapshot->last_seen_at->toIso8601String(),
        ];
    }
}
