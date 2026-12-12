<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The history of reported cron jobs: each failed or interrupted run, missed
 * schedule and recovery, for the Ops Board timeline. The jobs table only holds
 * each job's latest run. DATETIME: see 2026_12_07_000002.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_cron_job_events')) {
            Schema::create('monitored_system_cron_job_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->cascadeOnDelete();
                $table->string('job_name', 100);
                $table->string('type', 20);
                $table->string('detail', 255)->nullable();
                $table->dateTime('occurred_at');
                $table->timestamps();

                $table->index(['monitored_system_id', 'occurred_at'], 'cron_job_events_system_occurred_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_system_cron_job_events');
    }
};
