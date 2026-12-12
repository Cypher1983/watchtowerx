<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The latest run of each system cron job a BeaconX agent reports (BeaconX 9.1+,
 * `cron.jobs`): one row per system and job name, replaced on every beacon.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_cron_jobs')) {
            Schema::create('monitored_system_cron_jobs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->cascadeOnDelete();
                $table->string('name', 100);
                $table->string('status', 20)->nullable();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('finished_at')->nullable();
                $table->unsignedBigInteger('duration_ms')->nullable();
                $table->integer('exit_code')->nullable();
                $table->dateTime('last_success_at')->nullable();
                $table->string('hostname', 255)->nullable();
                $table->string('schedule', 100)->nullable();
                $table->boolean('overdue')->nullable();
                $table->dateTime('last_reported_at');
                $table->timestamps();

                $table->unique(['monitored_system_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_system_cron_jobs');
    }
};
