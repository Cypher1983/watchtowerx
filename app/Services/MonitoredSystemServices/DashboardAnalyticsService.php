<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Enums\Environment;
use App\Models\MonitoredSystem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard figures. Every uptime number uses UptimeEngine's single definition
 * (down while HTTP checks fail or the beacon is confirmed silent) through the
 * daily rollups; across systems, uptime is total down time over total observed
 * time, so a system with little history weighs little. Null means nothing was
 * observed, which is not the same as 0%.
 */
class DashboardAnalyticsService
{
    private const CURRENT_UPTIME_CACHE_SECONDS = 60;

    private const RANGE_CACHE_SECONDS = 900;

    private const ISP_ERRORS_CACHE_SECONDS = 300;

    /** Chart y-axis floor sits this many points below the lowest value. */
    private const CHART_FLOOR_MARGIN = 2;

    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly StatsRollupService $rollups,
    ) {}

    /**
     * Incidents per ISP over the range, for the systems in $environment (null: all).
     */
    public function getErrorsPerIspChartData(Carbon $startDate, Carbon $endDate, ?Environment $environment = null): array
    {
        $cacheKey = 'dashboard_isp_errors_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d').$this->environmentKey($environment);

        return cache()->remember($cacheKey, self::ISP_ERRORS_CACHE_SECONDS, function () use ($startDate, $endDate, $environment) {
            $systems = MonitoredSystem::where('is_active', true)
                ->inEnvironment($environment)
                ->with('isp')
                ->whereHas('isp', function ($query) {
                    $query->where('is_active', true);
                })
                ->get();

            $systemsByIsp = $systems->groupBy('isp.code');
            $allSystemIds = $systems->pluck('id')->all();
            $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk($allSystemIds, $startDate, $endDate);

            $ispIncidents = [];
            foreach ($systemsByIsp as $ispCode => $ispSystems) {
                $totalIncidents = $ispSystems->sum(fn ($s) => $outagesBySystem[$s->id]['total'] ?? 0);
                $ispIncidents[] = [
                    'isp_code' => $ispCode,
                    'isp_name' => $ispSystems->first()->isp->name,
                    'incident_count' => $totalIncidents,
                ];
            }

            usort($ispIncidents, fn ($a, $b) => $b['incident_count'] <=> $a['incident_count']);

            $labels = [];
            $data = [];
            foreach ($ispIncidents as $ispError) {
                $labels[] = $ispError['isp_code'];
                $data[] = (int) $ispError['incident_count'];
            }

            return [
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => 'Incidents',
                        'data' => $data,
                        'backgroundColor' => 'rgba(255, 123, 123, 0.8)',
                        'borderColor' => 'rgba(255, 123, 123, 1)',
                        'borderWidth' => 1,
                        'borderRadius' => 4,
                    ],
                ],
            ];
        });
    }

    public function calculateCurrentUptime(?Environment $environment = null): ?float
    {
        $cacheKey = 'dashboard_current_uptime_'.Carbon::today()->format('Y-m-d').$this->environmentKey($environment);

        return cache()->remember($cacheKey, self::CURRENT_UPTIME_CACHE_SECONDS, fn () => $this
            ->totalOver($this->activeSystems($environment), Carbon::today(), Carbon::now())
            ->uptimePercent());
    }

    public function calculateAverageUptimeForDateRange(Carbon $startDate, Carbon $endDate, ?Environment $environment = null): ?float
    {
        $cacheKey = 'dashboard_avg_uptime_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d').$this->environmentKey($environment);

        return cache()->remember($cacheKey, self::RANGE_CACHE_SECONDS, fn () => $this
            ->totalOver($this->activeSystems($environment), $startDate, $endDate)
            ->uptimePercent());
    }

    public function getUptimeChartData(Carbon $startDate, Carbon $endDate, ?Environment $environment = null): array
    {
        $cacheKey = 'dashboard_uptime_chart_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d').$this->environmentKey($environment);

        return cache()->remember($cacheKey, self::RANGE_CACHE_SECONDS, function () use ($startDate, $endDate, $environment) {
            $end = $endDate->copy()->min(Carbon::now());
            $totals = [];

            foreach ($this->activeSystems($environment) as $system) {
                foreach ($this->rollups->measureDays($system, $startDate->copy()->startOfDay(), $end) as $day => $measurement) {
                    $totals[$day] = isset($totals[$day]) ? $totals[$day]->plus($measurement) : $measurement;
                }
            }

            return $this->dailyChart($startDate, $endDate, $totals);
        });
    }

    public function getSiteUptimeChartData(int $systemId, Carbon $startDate, Carbon $endDate, ?Carbon $now = null): array
    {
        $system = MonitoredSystem::findOrFail($systemId);
        $end = $endDate->copy()->min($now ?? Carbon::now());

        return $this->dailyChart($startDate, $endDate, $this->rollups->measureDays($system, $startDate->copy()->startOfDay(), $end));
    }

    public function calculateSiteCurrentUptime(int $systemId, ?Carbon $now = null): ?float
    {
        $now ??= Carbon::now();

        return $this->rollups
            ->measureRange(MonitoredSystem::findOrFail($systemId), $now->copy()->startOfDay(), $now)
            ->uptimePercent();
    }

    /**
     * @return Collection<int, MonitoredSystem>
     */
    private function activeSystems(?Environment $environment = null): Collection
    {
        return MonitoredSystem::where('is_active', true)->inEnvironment($environment)->get();
    }

    /** Keeps each environment's cached figures apart; empty for all, as before. */
    private function environmentKey(?Environment $environment): string
    {
        return $environment === null ? '' : '_'.$environment->queryValue();
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $systems
     */
    private function totalOver(Collection $systems, Carbon $from, Carbon $to): UptimeMeasurement
    {
        $to = $to->copy()->min(Carbon::now());

        return $systems->reduce(
            fn (UptimeMeasurement $total, MonitoredSystem $system) => $total->plus($this->rollups->measureRange($system, $from, $to)),
            new UptimeMeasurement,
        );
    }

    /**
     * One point per calendar day from start to end; null where nothing was observed.
     *
     * @param  array<string, UptimeMeasurement>  $byDay
     */
    private function dailyChart(Carbon $startDate, Carbon $endDate, array $byDay): array
    {
        $labels = [];
        $data = [];

        for ($date = $startDate->copy()->startOfDay(); $date->lessThanOrEqualTo($endDate); $date->addDay()) {
            $labels[] = $date->format('M j');
            $data[] = isset($byDay[$date->toDateString()]) ? $byDay[$date->toDateString()]->uptimePercent() : null;
        }

        $values = array_filter($data, fn (?float $value) => $value !== null);

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'fill' => 'start',
                    'tension' => 0.3,
                    'pointRadius' => 4,
                    'backgroundColor' => 'rgba(84, 182, 218, 0.35)',
                    'borderColor' => 'rgba(21, 68, 210, 1)',
                    'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                ],
            ],
            'minUptime' => $values === [] ? 0 : max(0, min($values) - self::CHART_FLOOR_MARGIN),
            'maxUptime' => 100,
        ];
    }
}
