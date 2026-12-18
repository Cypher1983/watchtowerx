<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules cron:check-limits every five minutes through the UI-managed
 * scheduled_tasks table, so it can be paused in Settings. Each run alerts the
 * cron jobs that have not succeeded within their limit and the runs that took
 * too long; jobs without limits and without enough history are left alone.
 */
return new class extends Migration
{
    private const COMMAND = 'cron:check-limits';

    public function up(): void
    {
        $exists = DB::table('scheduled_tasks')
            ->where('command', self::COMMAND)
            ->whereNull('deleted_at')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('scheduled_tasks')->insert([
            'task_name' => 'Check cron job limits',
            'command' => self::COMMAND,
            'cron_expression' => '*/5 * * * *',
            'is_enabled' => true,
            'options' => json_encode(['withoutOverlapping' => true, 'runInBackground' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('scheduled_tasks')->where('command', self::COMMAND)->delete();
    }
};
