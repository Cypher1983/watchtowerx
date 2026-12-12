<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'beacon_silence_threshold_minutes')) {
                $table->unsignedTinyInteger('beacon_silence_threshold_minutes')
                    ->nullable()
                    ->after('last_beacon_at')
                    ->comment('Minutes of beacon silence before declaring offline. Null falls back to the global default (5 min).');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn('beacon_silence_threshold_minutes');
        });
    }
};
