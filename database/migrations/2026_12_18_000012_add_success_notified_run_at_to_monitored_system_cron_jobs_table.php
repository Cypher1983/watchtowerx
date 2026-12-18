<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The start of the last successful run announced for a job that has notify on
 * success, so each success is announced once however many beacons report it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('monitored_system_cron_jobs', 'success_notified_run_at')) {
            return;
        }

        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dateTime('success_notified_run_at')->nullable()->after('long_run_alerted_run_at');
        });
    }

    public function down(): void
    {
        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dropColumn('success_notified_run_at');
        });
    }
};
