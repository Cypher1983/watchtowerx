<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings people give a cron job on the site page, kept on the job's row
 * (beacons only write its run fields): a friendly name, an owner, how critical
 * it is, whether a success is announced, how long it may go without
 * succeeding, how long a run may take, and whether its alerts are muted.
 * Every existing job keeps today's behaviour: normal, nothing announced, no
 * limits, not muted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('monitored_system_cron_jobs', 'display_name')) {
            return;
        }

        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->string('display_name', 100)->nullable()->after('name');
            $table->string('owner', 100)->nullable()->after('display_name');
            $table->string('criticality', 20)->default('normal')->after('owner');
            $table->boolean('notify_on_success')->default(false)->after('criticality');
            $table->unsignedSmallInteger('must_succeed_within_hours')->nullable()->after('notify_on_success');
            $table->unsignedInteger('max_run_minutes')->nullable()->after('must_succeed_within_hours');
            $table->boolean('muted')->default(false)->after('max_run_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('monitored_system_cron_jobs', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'owner', 'criticality', 'notify_on_success', 'must_succeed_within_hours', 'max_run_minutes', 'muted']);
        });
    }
};
