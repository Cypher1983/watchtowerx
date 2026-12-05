<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\MonitoredSystemServices\StatsRollupService;
use App\Services\MonitoredSystemServices\UptimeMeasurement;
use Illuminate\Support\Facades\Cache;

/**
 * 30-day figures for the Ops Board's KPI row, over the systems linked to a
 * Resolv application. They move slowly, so they are cached for a few minutes.
 */
class OpsBoardStatsService
{
    private const WINDOW_DAYS = 30;

    private const CACHE_SECONDS = 300;

    private const CACHE_KEY = 'ops_board:stats';

    /** Less observed time than this is too little to quote an uptime for (as for one system). */
    private const UPTIME_BASELINE_MIN_SECONDS = 86400;

    public function __construct(
        private readonly StatsRollupService $rollups,
        private readonly IncidentCountingService $incidents,
    ) {}

    /**
     * uptime_percent: down time over observed time, summed across the systems,
     * so a system watched for longer weighs more. mean_recovery_seconds: the
     * window's down time divided by its outages. Either is null without
     * enough history.
     *
     * @return array{uptime_percent: ?float, mean_recovery_seconds: ?int, outages: int, window_days: int}
     */
    public function stats(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->measure());
    }

    /**
     * @return array{uptime_percent: ?float, mean_recovery_seconds: ?int, outages: int, window_days: int}
     */
    private function measure(): array
    {
        $from = now()->subDays(self::WINDOW_DAYS);
        $to = now();

        $systems = MonitoredSystem::query()
            ->where('is_active', true)
            ->whereNotNull('resolv_application_slug')
            ->get(['id']);

        $total = $systems->reduce(
            fn (UptimeMeasurement $sum, MonitoredSystem $system) => $sum->plus($this->rollups->measureRange($system, $from, $to)),
            new UptimeMeasurement,
        );

        $outages = (int) collect($this->incidents->countOutagesForSystemsBulk($systems->modelKeys(), $from, $to))->sum('total');

        return [
            'uptime_percent' => $total->observedSeconds >= self::UPTIME_BASELINE_MIN_SECONDS ? $total->uptimePercent() : null,
            'mean_recovery_seconds' => $outages > 0 ? intdiv($total->downSeconds, $outages) : null,
            'outages' => $outages,
            'window_days' => self::WINDOW_DAYS,
        ];
    }
}
