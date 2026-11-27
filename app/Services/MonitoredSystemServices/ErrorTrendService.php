<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\Error;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * How often each grouped error happened on each of the last few days, for the
 * small trend bars on the Errors page. One query for the whole page of groups.
 */
class ErrorTrendService
{
    /** Days in each trend, ending today. */
    public const DAYS = 7;

    /**
     * @param  Collection<int, Error>  $groups  grouped rows (system_id, error_code, error_type, error_message)
     * @return array<string, list<int>> counts per day, oldest first, keyed by self::key()
     */
    public function dailyCounts(Collection $groups, Carbon $now): array
    {
        if ($groups->isEmpty()) {
            return [];
        }

        $firstDay = $now->copy()->startOfDay()->subDays(self::DAYS - 1);
        $emptyDays = [];
        for ($day = $firstDay->copy(); $day->lessThanOrEqualTo($now); $day->addDay()) {
            $emptyDays[$day->toDateString()] = 0;
        }

        $counts = [];
        foreach ($groups as $group) {
            $counts[self::key($group->system_id, $group->error_code, $group->error_type, $group->error_message)] = $emptyDays;
        }

        Error::whereIn('system_id', $groups->pluck('system_id')->filter()->unique()->values()->all())
            ->where('occurred_at', '>=', $firstDay)
            ->where('occurred_at', '<=', $now)
            ->select(['id', 'system_id', 'error_code', 'error_type', 'error_message', 'occurred_at'])
            ->lazyById()
            ->each(function (Error $error) use (&$counts): void {
                $key = self::key($error->system_id, $error->error_code, $error->error_type, $error->error_message);
                // The query only returns rows with occurred_at in range.
                $day = $error->occurred_at->toDateString();

                if (isset($counts[$key][$day])) {
                    $counts[$key][$day]++;
                }
            });

        return array_map(fn (array $byDay): array => array_values($byDay), $counts);
    }

    /**
     * The identity of an error group: same site, code, type and message.
     */
    public static function key(mixed $systemId, mixed $code, mixed $type, mixed $message): string
    {
        return implode('|', [(string) $systemId, (string) $code, (string) $type, md5((string) $message)]);
    }
}
