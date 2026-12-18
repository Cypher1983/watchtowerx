<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\ProductRelease;
use App\Services\Releases\VersionStatusService;
use App\Services\Security\AgentFacts;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * How a site's BeaconX agent is doing, for the site page's Agent tab: when it
 * last reported and how regularly, its version against the newest release,
 * the reports WatchTowerX turned away (validation and ingestion failures) and
 * the times it went silent. All of it is already recorded; the raw payload of
 * a rejected report never leaves the server.
 */
class AgentHealthService
{
    /** How far back rejected reports and silences go. */
    public const HISTORY_DAYS = 30;

    /** Rows of each list sent to the page, newest first. */
    public const MAX_ROWS = 50;

    /** The window the report cadence is measured over. */
    private const CADENCE_HOURS = 24;

    /** A rejected report's message is cut to this length. */
    private const MESSAGE_LIMIT = 300;

    /** The kinds of rejected report, as stored in monitored_system_beacon_errors.type. */
    private const REJECTED_TYPES = ['validation_failure', 'ingestion_failure'];

    public function __construct(
        private readonly AgentFacts $facts,
        private readonly VersionStatusService $versions,
    ) {}

    /** Shown instead of an ingestion failure's exception, which may quote SQL, to those who may not edit the site. */
    public const INGESTION_SUMMARY = 'WatchTowerX could not store the report.';

    /**
     * @param  bool  $details  whether the viewer may read ingestion failures' messages (they may edit the site)
     * @return array<string, mixed>
     */
    public function forSystem(MonitoredSystem $system, CarbonInterface $now, bool $details = false): array
    {
        $since = $now->copy()->subDays(self::HISTORY_DAYS);
        $facts = $this->facts->latest($system) ?? [];
        $version = is_string($facts['beaconx_version'] ?? null) ? $facts['beaconx_version'] : null;
        $globalThreshold = (int) app_config('beacon_silence_threshold_minutes', MonitoredSystem::DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES);

        return [
            'enabled' => (bool) $system->enable_beaconx_monitoring,
            'last_beacon_at' => $system->last_beacon_at?->toIso8601String(),
            'beacon_online' => $system->beacon_online,
            'silence_threshold_minutes' => $system->beacon_silence_threshold_minutes ?? $globalThreshold,
            'version' => $version,
            'version_rating' => $this->versions->rate(ProductRelease::PRODUCT_BEACONX, $version),
            'environment' => is_string($facts['environment'] ?? null) ? $facts['environment'] : null,
            'cadence' => $this->cadence($system, $now),
            'history_days' => self::HISTORY_DAYS,
            'silences' => $this->silences($system, $since, $now),
            'rejected' => $this->rejected($system, $since, $details),
        ];
    }

    /**
     * How many reports arrived in the last day and the usual gap between them.
     *
     * @return array{hours: int, reports: int, median_interval_seconds: ?int, longest_gap_seconds: ?int}
     */
    private function cadence(MonitoredSystem $system, CarbonInterface $now): array
    {
        $times = $system->healthLogs()
            ->where('created_at', '>=', $now->copy()->subHours(self::CADENCE_HOURS))
            ->orderBy('created_at')
            ->pluck('created_at')
            ->map(fn ($at) => $at->getTimestamp())
            ->values()
            ->all();

        $gaps = [];
        for ($i = 1, $count = count($times); $i < $count; $i++) {
            $gaps[] = $times[$i] - $times[$i - 1];
        }
        sort($gaps);

        return [
            'hours' => self::CADENCE_HOURS,
            'reports' => count($times),
            'median_interval_seconds' => $gaps === [] ? null : $gaps[intdiv(count($gaps), 2)],
            'longest_gap_seconds' => $gaps === [] ? null : end($gaps),
        ];
    }

    /**
     * Silences that began in the window or are still open, newest first; only
     * confirmed ones (CONFIRMED_AFTER_MISSES) counted as outages.
     *
     * @return array{total: int, confirmed: int, items: list<array<string, mixed>>}
     */
    private function silences(MonitoredSystem $system, CarbonInterface $since, CarbonInterface $now): array
    {
        $query = fn () => MonitoredSystemBeaconError::query()
            ->where('monitored_system_id', $system->id)
            ->where('type', 'silence')
            ->where(fn ($q) => $q->where('occurred_at', '>=', $since)->orWhereNull('resolved_at'));

        $items = $query()->orderByDesc('occurred_at')->limit(self::MAX_ROWS)->get()
            ->map(fn (MonitoredSystemBeaconError $silence): array => [
                'id' => $silence->id,
                'started_at' => $silence->occurred_at->toIso8601String(),
                'ended_at' => $silence->resolved_at?->toIso8601String(),
                'seconds' => (int) $silence->occurred_at->diffInSeconds($silence->resolved_at ?? $now),
                'confirmed' => $silence->isConfirmedSilence(),
                'misses' => (int) $silence->consecutive_failures,
            ])
            ->values()
            ->all();

        return [
            'total' => $query()->count(),
            'confirmed' => $query()->confirmedSilences()->count(),
            'items' => $items,
        ];
    }

    /**
     * Reports WatchTowerX turned away, newest first, with why; never the payload.
     *
     * @return array{total: int, by_type: array<string, int>, items: list<array{id: int, type: string, message: string, at: string}>}
     */
    private function rejected(MonitoredSystem $system, CarbonInterface $since, bool $details): array
    {
        $query = fn () => MonitoredSystemBeaconError::query()
            ->where('monitored_system_id', $system->id)
            ->whereIn('type', self::REJECTED_TYPES)
            ->where('occurred_at', '>=', $since);

        $byType = [];
        foreach (self::REJECTED_TYPES as $type) {
            $byType[$type] = $query()->where('type', $type)->count();
        }

        $items = $query()->orderByDesc('occurred_at')->limit(self::MAX_ROWS)
            ->get(['id', 'type', 'message', 'occurred_at'])
            ->map(fn (MonitoredSystemBeaconError $error): array => [
                'id' => $error->id,
                'type' => (string) $error->type,
                'message' => $error->type === 'ingestion_failure' && ! $details
                    ? self::INGESTION_SUMMARY
                    : Str::limit((string) $error->message, self::MESSAGE_LIMIT),
                'at' => $error->occurred_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return ['total' => array_sum($byType), 'by_type' => $byType, 'items' => $items];
    }
}
