<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per system per finished hour (app timezone) that had BeaconX reports:
 * averages and peaks of the health logs, the queue and database figures, the
 * network bytes moved and any restart. Filled by health:rollup-hours for the
 * site page's 7- and 30-day views. Derived data: the health logs it comes from
 * are never deleted, so any hour can be rebuilt. No ON DELETE, as systems are
 * soft-deleted. Event times are DATETIME (prod runs with
 * explicit_defaults_for_timestamp off).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('monitored_system_health_hours')) {
            return;
        }

        Schema::create('monitored_system_health_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitored_system_id')->constrained()->restrictOnDelete();
            $table->dateTime('hour_start');
            $table->unsignedInteger('reports');

            $table->decimal('cpu_avg', 5, 2)->nullable();
            $table->decimal('cpu_max', 5, 2)->nullable();
            $table->decimal('ram_avg', 5, 2)->nullable();
            $table->decimal('ram_max', 5, 2)->nullable();
            $table->decimal('disk_avg', 5, 2)->nullable();
            $table->decimal('disk_max', 5, 2)->nullable();

            $table->unsignedInteger('pending_jobs_max')->nullable();
            $table->unsignedInteger('failed_jobs_max')->nullable();
            $table->unsignedInteger('sessions_max')->nullable();

            $table->decimal('response_ms_avg', 10, 2)->nullable();
            $table->decimal('response_ms_max', 10, 2)->nullable();
            $table->decimal('db_latency_ms_avg', 10, 2)->nullable();
            $table->decimal('db_latency_ms_max', 10, 2)->nullable();
            $table->decimal('db_connections_pct_max', 5, 2)->nullable();

            // Bytes moved over network_seconds of report pairs whose counters could be compared.
            $table->unsignedBigInteger('rx_bytes')->nullable();
            $table->unsignedBigInteger('tx_bytes')->nullable();
            $table->unsignedInteger('network_seconds')->nullable();

            $table->unsignedSmallInteger('reboots')->default(0);
            $table->dateTime('last_reboot_at')->nullable();

            $table->timestamps();

            $table->unique(['monitored_system_id', 'hour_start'], 'health_hours_system_hour_unique');
            $table->index('hour_start');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_system_health_hours');
    }
};
