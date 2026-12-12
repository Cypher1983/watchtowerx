<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'http_checks_enabled')) {
                $table->boolean('http_checks_enabled')->default(true)->after('enable_cron_monitoring');
            }
            if (! Schema::hasColumn('monitored_systems', 'beacon_alerts_enabled')) {
                $table->boolean('beacon_alerts_enabled')->default(true)->after('enable_beaconx_monitoring');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['http_checks_enabled', 'beacon_alerts_enabled']);
        });
    }
};
