<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Cron\CronExpression;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Before misses were counted per check cycle, every silence row stored
 * consecutive_failures = 1 regardless of how long it lasted. Uptime now only
 * counts confirmed silences (>= 2 consecutive missed checks), so without this
 * every historic outage would silently disappear from uptime.
 *
 * Estimate each such row's miss count from its duration and the heartbeat check
 * cadence: one miss when detected plus one per further check cycle it lasted.
 * Sub-cycle "flicker" silences stay at 1 (unconfirmed); real outages become
 * confirmed. Rows already counted above 1 are left alone.
 */
return new class extends Migration
{
    private const FALLBACK_CHECK_INTERVAL_SECONDS = 120; // prod schedule: */2 * * * *

    public function up(): void
    {
        $interval = $this->checkIntervalSeconds();

        DB::table('monitored_system_beacon_errors')
            ->where('type', 'silence')
            ->where('consecutive_failures', '<=', 1)
            ->select(['id', 'occurred_at', 'resolved_at'])
            ->chunkById(500, function ($silences) use ($interval) {
                foreach ($silences as $silence) {
                    $end = $silence->resolved_at ? Carbon::parse($silence->resolved_at) : now();
                    $seconds = max(0, Carbon::parse($silence->occurred_at)->diffInSeconds($end, false));

                    DB::table('monitored_system_beacon_errors')
                        ->where('id', $silence->id)
                        ->update(['consecutive_failures' => 1 + intdiv((int) $seconds, $interval)]);
                }
            });
    }

    public function down(): void
    {
        // Irreversible: the original values were all 1 and carried no information.
    }

    private function checkIntervalSeconds(): int
    {
        $cron = ScheduledTask::where('command', 'app:check-heartbeats')->value('cron_expression');

        if (! $cron || ! CronExpression::isValidExpression($cron)) {
            return self::FALLBACK_CHECK_INTERVAL_SECONDS;
        }

        $expression = new CronExpression($cron);
        $next = Carbon::instance($expression->getNextRunDate());
        $after = Carbon::instance($expression->getNextRunDate($next));

        return max(60, (int) $next->diffInSeconds($after));
    }
};
