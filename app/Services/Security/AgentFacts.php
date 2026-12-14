<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use Illuminate\Support\Collection;

/**
 * The facts finding sources read from BeaconX agents: which sites report, and
 * the newest snapshot of each that carries versions.
 */
class AgentFacts
{
    /** The newest snapshot can be empty (an agent reporting no runtime); look this far back. */
    private const SNAPSHOTS_SEARCHED = 5;

    /** @var array<int, array<string, mixed>|null> */
    private array $latest = [];

    /**
     * Active sites with BeaconX monitoring on, with their server.
     *
     * @return Collection<int, MonitoredSystem>
     */
    public function reportingSystems(): Collection
    {
        return MonitoredSystem::query()
            ->where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->with('server')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latest(MonitoredSystem $system): ?array
    {
        if (array_key_exists($system->id, $this->latest)) {
            return $this->latest[$system->id];
        }

        $snapshot = $system->agentSnapshots()
            ->latest('last_seen_at')
            ->limit(self::SNAPSHOTS_SEARCHED)
            ->get()
            ->first(fn (MonitoredSystemAgentSnapshot $snapshot) => ! empty($snapshot->facts['runtime']));

        return $this->latest[$system->id] = $snapshot?->facts;
    }
}
