<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What cron:check-limits last alerted for a job: when it alerted that the job
 * had not succeeded within its limit (cleared by the next success), and the
 * start of the run it alerted as running too long, so each is alerted once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('monitored_system_cron_jobs', 'must_succeed_alerted_at')) {
            return;
        }

        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dateTime('must_succeed_alerted_at')->nullable()->after('alerted_run_at');
            $table->dateTime('long_run_alerted_run_at')->nullable()->after('must_succeed_alerted_at');
        });
    }

    public function down(): void
    {
        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dropColumn(['must_succeed_alerted_at', 'long_run_alerted_run_at']);
        });
    }
};
