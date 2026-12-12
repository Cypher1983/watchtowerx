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
            if (! Schema::hasColumn('monitored_systems', 'api_token')) {
                $table->string('api_token', 255)->nullable()->after('enable_beaconx_monitoring');
            }
            if (! Schema::hasColumn('monitored_systems', 'last_beacon_at')) {
                $table->timestamp('last_beacon_at')->nullable()->after('api_token');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['api_token', 'last_beacon_at']);
        });
    }
};
