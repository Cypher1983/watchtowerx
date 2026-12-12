<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HTTP probes and BeaconX heartbeats used to overwrite the same status /
 * is_online / consecutive_failures fields, so on a system with both they
 * flipped each other (masked outages, spurious UP alerts). Each signal now keeps
 * its own state; status / is_online become derived: Down if either signal is
 * confirmed Down. NULL means "not monitored" (HTTP) or "pending" (beacon).
 */
return new class extends Migration
{
    private const CONFIRMED_AFTER_MISSES = 2;

    public function up(): void
    {
        // Already there: skip the backfill too, so live states are not recomputed.
        if (Schema::hasColumns('monitored_systems', ['http_online', 'beacon_online'])) {
            return;
        }

        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->boolean('http_online')->nullable()->after('is_online');
            $table->boolean('beacon_online')->nullable()->after('http_online');
        });

        // HTTP: only systems the URL monitor actually probes have an HTTP state.
        $probed = DB::table('monitored_systems')
            ->where('enable_cron_monitoring', true)
            ->where('http_checks_enabled', true)
            ->get(['id', 'is_online']);

        foreach ($probed as $system) {
            DB::table('monitored_systems')->where('id', $system->id)->update(['http_online' => (bool) $system->is_online]);
        }

        // Beacon: pending until the first report; down while a confirmed silence is open.
        foreach (DB::table('monitored_systems')->where('enable_beaconx_monitoring', true)->whereNotNull('last_beacon_at')->pluck('id') as $id) {
            $silent = DB::table('monitored_system_beacon_errors')
                ->where('monitored_system_id', $id)
                ->where('type', 'silence')
                ->whereNull('resolved_at')
                ->where('consecutive_failures', '>=', self::CONFIRMED_AFTER_MISSES)
                ->exists();

            DB::table('monitored_systems')->where('id', $id)->update(['beacon_online' => ! $silent]);
        }
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['http_online', 'beacon_online']);
        });
    }
};
