<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Beacon silent alerts were throttled with monitored_systems.last_alert_sent_at,
 * the same field HTTP down alerts use, so on a system with both signals one
 * alert stream suppressed or reset the other. The throttle now lives on the
 * silence (one per outage). Open silences inherit the system's current value so
 * nothing is re-alerted on deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Already there: skip the backfill too, so live alert times are not overwritten.
        if (Schema::hasColumn('monitored_system_beacon_errors', 'last_alert_sent_at')) {
            return;
        }

        Schema::table('monitored_system_beacon_errors', function (Blueprint $table) {
            $table->timestamp('last_alert_sent_at')->nullable()->after('resolved_at');
        });

        $open = DB::table('monitored_system_beacon_errors as e')
            ->join('monitored_systems as s', 's.id', '=', 'e.monitored_system_id')
            ->where('e.type', 'silence')
            ->whereNull('e.resolved_at')
            ->whereNotNull('s.last_alert_sent_at')
            ->get(['e.id', 's.last_alert_sent_at']);

        foreach ($open as $silence) {
            DB::table('monitored_system_beacon_errors')
                ->where('id', $silence->id)
                ->update(['last_alert_sent_at' => $silence->last_alert_sent_at]);
        }
    }

    public function down(): void
    {
        Schema::table('monitored_system_beacon_errors', function (Blueprint $table) {
            $table->dropColumn('last_alert_sent_at');
        });
    }
};
