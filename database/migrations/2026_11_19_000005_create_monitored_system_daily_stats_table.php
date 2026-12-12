<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per system per finished day (app timezone), derived from the raw
 * status logs, beacon errors and health logs by stats:rollup. Derived data:
 * it can always be rebuilt from the raw history, which is never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_daily_stats')) {
            Schema::create('monitored_system_daily_stats', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained()->restrictOnDelete();
                $table->date('date');

                // UptimeEngine measurement for the day.
                $table->unsignedInteger('observed_seconds');
                $table->unsignedInteger('down_seconds');
                $table->unsignedInteger('http_down_seconds');
                $table->unsignedInteger('beacon_down_seconds');

                // Activity counts.
                $table->unsignedInteger('http_checks');
                $table->unsignedInteger('http_failed_checks');
                $table->unsignedInteger('beacons');
                $table->unsignedInteger('confirmed_silences');
                $table->unsignedInteger('silences');
                $table->decimal('avg_response_time_ms', 10, 2)->nullable();
                $table->unsignedInteger('max_response_time_ms')->nullable();

                $table->timestamps();

                $table->unique(['monitored_system_id', 'date']);
                $table->index('date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_system_daily_stats');
    }
};
