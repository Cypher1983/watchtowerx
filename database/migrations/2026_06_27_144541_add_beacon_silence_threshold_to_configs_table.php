<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Already there: skip the seed too, so a changed threshold is not reset to 5.
        if (Schema::hasColumn('configs', 'beacon_silence_threshold_minutes')) {
            return;
        }

        Schema::table('configs', function (Blueprint $table) {
            $table->unsignedTinyInteger('beacon_silence_threshold_minutes')
                ->default(5)
                ->after('url_monitor_timeout_seconds')
                ->comment('Global default minutes of beacon silence before declaring a server offline.');
        });

        // Seed the existing singleton row with the default.
        DB::table('configs')->update(['beacon_silence_threshold_minutes' => 5]);
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('beacon_silence_threshold_minutes');
        });
    }
};
