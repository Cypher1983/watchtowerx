<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the current (or last) outage was escalated to the people on call. Like
 * outage_acknowledged_at, it counts for an outage only when it is no older than
 * last_downtime_at. DATETIME, not TIMESTAMP: see
 * 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dateTime('escalated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn('escalated_at');
        });
    }
};
