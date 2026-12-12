<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'resource_alert_thresholds')) {
                $table->json('resource_alert_thresholds')
                    ->nullable()
                    ->after('url_monitor_timeout_seconds');
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('resource_alert_thresholds');
        });
    }
};
