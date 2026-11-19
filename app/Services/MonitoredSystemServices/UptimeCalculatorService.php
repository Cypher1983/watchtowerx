<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;

/**
 * A system's rolling 30-day uptime percentage (the cached uptime_30d), by the
 * one uptime definition in UptimeEngine: down while HTTP checks fail or the
 * beacon is confirmed silent, over the time either signal was observed.
 * Finished days come from the daily rollups, the rest from raw history.
 */
class UptimeCalculatorService
{
    private const WINDOW_DAYS = 30;

    /** Less observed time than this is too little to quote an uptime for. */
    private const UPTIME_BASELINE_MIN_SECONDS = 86400;

    public function __construct(private readonly StatsRollupService $rollups) {}

    public function calculate(MonitoredSystem $system): ?float
    {
        $measurement = $this->rollups->measureRange($system, now()->subDays(self::WINDOW_DAYS), now());

        if ($measurement->observedSeconds < self::UPTIME_BASELINE_MIN_SECONDS) {
            return null;
        }

        return $measurement->uptimePercent();
    }
}
