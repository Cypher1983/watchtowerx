<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use Carbon\CarbonInterface;

/**
 * Stores the slow-changing part of a BeaconX payload once per distinct value
 * per system, so each health log keeps only its per-beacon metrics.
 */
class AgentSnapshotService
{
    /**
     * last_seen_at is a coarse "still reported" marker; refreshing it on every
     * beacon would turn each beacon into an extra write.
     */
    private const LAST_SEEN_RESOLUTION_MINUTES = 60;

    public function __construct(private readonly HealthLogPayloadSplitter $splitter) {}

    /**
     * Records the payload's agent facts for the system and returns the slim
     * metrics to store on the health log, with the snapshot to link it to.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: array<string, mixed>, 1: MonitoredSystemAgentSnapshot}
     */
    public function store(MonitoredSystem $system, array $payload, CarbonInterface $seenAt): array
    {
        [$metrics, $facts] = $this->splitter->split($payload);

        $snapshot = $system->agentSnapshots()->firstOrCreate(
            ['hash' => $this->splitter->hash($facts)],
            [
                'facts' => $this->splitter->normalize($facts),
                'first_seen_at' => $seenAt,
                'last_seen_at' => $seenAt,
            ],
        );

        if (! $snapshot->wasRecentlyCreated) {
            $this->widenSeenRange($snapshot, $seenAt);
        }

        return [$metrics, $snapshot];
    }

    /**
     * Rebuilds the payload a health log was originally stored with.
     *
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    public function restore(array $metrics, ?MonitoredSystemAgentSnapshot $snapshot): array
    {
        return $snapshot ? $this->splitter->merge($metrics, $snapshot->facts ?? []) : $metrics;
    }

    /**
     * Conditional updates, so a writer holding a stale copy (the backfill running
     * alongside live beacons) can only widen the range, never narrow it.
     */
    private function widenSeenRange(MonitoredSystemAgentSnapshot $snapshot, CarbonInterface $seenAt): void
    {
        if ($seenAt->lessThan($snapshot->first_seen_at)) {
            MonitoredSystemAgentSnapshot::whereKey($snapshot->id)
                ->where('first_seen_at', '>', $seenAt)
                ->update(['first_seen_at' => $seenAt]);
        }

        if ($seenAt->greaterThanOrEqualTo($snapshot->last_seen_at->copy()->addMinutes(self::LAST_SEEN_RESOLUTION_MINUTES))) {
            MonitoredSystemAgentSnapshot::whereKey($snapshot->id)
                ->where('last_seen_at', '<', $seenAt)
                ->update(['last_seen_at' => $seenAt]);
        }
    }
}
