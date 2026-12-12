<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'enable_cron_monitoring')) {
                $table->boolean('enable_cron_monitoring')->default(true)->after('last_alert_sent_at');
            }
            if (! Schema::hasColumn('monitored_systems', 'enable_beaconx_monitoring')) {
                $table->boolean('enable_beaconx_monitoring')->default(false)->after('enable_cron_monitoring');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['enable_cron_monitoring', 'enable_beaconx_monitoring']);
        });
    }
};
