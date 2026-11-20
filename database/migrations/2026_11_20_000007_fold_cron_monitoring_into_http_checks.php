<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * http_checks_enabled becomes the only switch for HTTP probing; before, a system
 * was probed only when enable_cron_monitoring was on too, and enabling BeaconX
 * switched cron off, so hybrid systems were never probed.
 *
 * A system that was not probed because cron was off and that has no beacon
 * either keeps not being probed: its HTTP checks are turned off. BeaconX systems
 * with HTTP checks on start being probed, as intended. enable_cron_monitoring
 * itself is left as it was (no longer read).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('monitored_systems')
            ->where('http_checks_enabled', true)
            ->where('enable_cron_monitoring', false)
            ->where('enable_beaconx_monitoring', false)
            ->update(['http_checks_enabled' => false]);
    }

    public function down(): void
    {
        // enable_cron_monitoring is untouched, so the old behaviour still follows from it.
    }
};
