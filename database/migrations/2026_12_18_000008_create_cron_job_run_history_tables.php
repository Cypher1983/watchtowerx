<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cron job run history. monitored_system_cron_job_runs keeps one row per run:
 * every failed or interrupted run, and every run of a job that runs hourly or
 * less often. A frequent job's successful runs are counted per day in
 * monitored_system_cron_job_days instead (count, total, shortest and longest
 * duration), so nothing stored is ever dropped. Both key on the system and the
 * job's name, not the cron job row, so history outlives a job's row; no ON
 * DELETE, as systems are soft-deleted. monitored_system_cron_jobs gets
 * last_run_recorded_at, the start of the newest run recorded, so a run seen in
 * several beacons is recorded once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_cron_job_runs')) {
            Schema::create('monitored_system_cron_job_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('job_name', 100);
                $table->string('status', 20);
                $table->dateTime('started_at');
                $table->dateTime('finished_at')->nullable();
                $table->unsignedBigInteger('duration_ms')->nullable();
                $table->integer('exit_code')->nullable();
                $table->timestamps();

                $table->unique(['monitored_system_id', 'job_name', 'started_at'], 'cron_job_runs_system_job_start_unique');
                $table->index(['monitored_system_id', 'started_at'], 'cron_job_runs_system_start_index');
            });
        }

        if (! Schema::hasTable('monitored_system_cron_job_days')) {
            Schema::create('monitored_system_cron_job_days', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('job_name', 100);
                $table->date('date');
                $table->unsignedInteger('successes');
                $table->unsignedBigInteger('total_duration_ms');
                $table->unsignedBigInteger('shortest_ms')->nullable();
                $table->unsignedBigInteger('longest_ms')->nullable();
                $table->timestamps();

                $table->unique(['monitored_system_id', 'job_name', 'date'], 'cron_job_days_system_job_date_unique');
                $table->index(['monitored_system_id', 'date'], 'cron_job_days_system_date_index');
            });
        }

        if (! Schema::hasColumn('monitored_system_cron_jobs', 'last_run_recorded_at')) {
            Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
                $table->dateTime('last_run_recorded_at')->nullable()->after('last_success_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('monitored_system_cron_jobs', 'last_run_recorded_at')) {
            Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
                $table->dropColumn('last_run_recorded_at');
            });
        }

        Schema::dropIfExists('monitored_system_cron_job_days');
        Schema::dropIfExists('monitored_system_cron_job_runs');
    }
};
