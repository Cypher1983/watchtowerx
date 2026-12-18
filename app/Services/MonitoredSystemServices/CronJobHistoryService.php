<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Carbon\CarbonInterface;

/**
 * Each cron job's recent history for the site page: a strip of days with how
 * many runs succeeded and failed, and the share that succeeded over 7 and 30
 * days, from the recorded runs and the frequent jobs' daily counts.
 */
class CronJobHistoryService
{
    /** Days in the strip, ending today. */
    public const STRIP_DAYS = 14;

    /** The windows the success rate is given for, in days. */
    public const RATE_DAYS = [7, 30];

    /**
     * @return array<string, array{days: list<array{date: string, successes: int, failures: int}>, rates: array<int, ?float>}>
     */
    public function forSystem(MonitoredSystem $system, CarbonInterface $now): array
    {
        $today = $now->copy()->startOfDay();
        $from = $today->copy()->subDays(max(self::RATE_DAYS) - 1);

        // counts[job][Y-m-d] = [successes, failures]
        $counts = [];

        $runs = $system->cronJobRuns()
            ->where('started_at', '>=', $from)
            ->get(['job_name', 'status', 'started_at']);

        foreach ($runs as $run) {
            $date = $run->started_at->toDateString();
            $counts[$run->job_name][$date] ??= [0, 0];
            $counts[$run->job_name][$date][$run->status === 'success' ? 0 : 1]++;
        }

        $days = $system->cronJobDays()
            ->where('date', '>=', $from->toDateString())
            ->get(['job_name', 'date', 'successes']);

        foreach ($days as $day) {
            $date = $day->date->toDateString();
            $counts[$day->job_name][$date] ??= [0, 0];
            $counts[$day->job_name][$date][0] += $day->successes;
        }

        $history = [];

        foreach ($counts as $job => $byDate) {
            $history[(string) $job] = [
                'days' => $this->strip($byDate, $today),
                'rates' => $this->rates($byDate, $today),
            ];
        }

        return $history;
    }

    /**
     * @param  array<string, array{0: int, 1: int}>  $byDate
     * @return list<array{date: string, successes: int, failures: int}>
     */
    private function strip(array $byDate, CarbonInterface $today): array
    {
        $strip = [];

        for ($i = self::STRIP_DAYS - 1; $i >= 0; $i--) {
            $date = $today->copy()->subDays($i)->toDateString();
            [$successes, $failures] = $byDate[$date] ?? [0, 0];
            $strip[] = ['date' => $date, 'successes' => $successes, 'failures' => $failures];
        }

        return $strip;
    }

    /**
     * The share of runs that succeeded per window, in percent; null with no runs.
     *
     * @param  array<string, array{0: int, 1: int}>  $byDate
     * @return array<int, ?float>
     */
    private function rates(array $byDate, CarbonInterface $today): array
    {
        $rates = [];

        foreach (self::RATE_DAYS as $window) {
            $since = $today->copy()->subDays($window - 1)->toDateString();
            $successes = 0;
            $total = 0;

            foreach ($byDate as $date => [$ok, $failed]) {
                if ($date >= $since) {
                    $successes += $ok;
                    $total += $ok + $failed;
                }
            }

            $rates[$window] = $total === 0 ? null : round($successes / $total * 100, 1);
        }

        return $rates;
    }
}
