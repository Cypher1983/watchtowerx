<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beacons used to push the agent's in-app response time (always 0 in practice)
 * into response_times, mixing it with HTTP probe latency. That column is only a
 * cache of the last checks: rebuild it from the HTTP status logs for every
 * system that has run a beacon (empty when HTTP checks are off, so a
 * beacon-only system shows no stale latency). Nothing is lost: each HTTP check keeps its
 * response_time in the status logs and each beacon keeps avg_response_time on
 * its health log.
 */
return new class extends Migration
{
    /** Same window as MonitoredSystem::addResponseTime(). */
    private const KEEP_LAST = 10;

    public function up(): void
    {
        DB::table('monitored_systems')
            ->where('enable_beaconx_monitoring', true)
            ->orWhereNotNull('last_beacon_at')
            ->orderBy('id')
            ->get(['id', 'http_checks_enabled'])
            ->each(function (object $system) {
                $latencies = ! $system->http_checks_enabled ? [] : DB::table('monitored_system_status_logs')
                    ->where('monitored_system_id', $system->id)
                    ->where('source', 'http')
                    ->whereNotNull('response_time')
                    ->orderByDesc('checked_at')
                    ->limit(self::KEEP_LAST)
                    ->pluck('response_time')
                    ->map(fn ($latency) => (float) $latency)
                    ->all();

                DB::table('monitored_systems')->where('id', $system->id)->update([
                    'response_times' => $latencies === [] ? null : json_encode($latencies),
                ]);
            });
    }

    public function down(): void
    {
        // A rebuilt cache; the mixed values it replaced are still on the health logs.
    }
};
