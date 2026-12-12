<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was last alerted for a cron job, so each failed run or missed schedule
 * alerts once and the job's recovery can be announced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_system_cron_jobs', 'alerted_problem')) {
                $table->string('alerted_problem', 20)->nullable()->after('last_reported_at');
            }
            if (! Schema::hasColumn('monitored_system_cron_jobs', 'alerted_run_at')) {
                $table->dateTime('alerted_run_at')->nullable()->after('alerted_problem');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dropColumn(['alerted_problem', 'alerted_run_at']);
        });
    }
};
