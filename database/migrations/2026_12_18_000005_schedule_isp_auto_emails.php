<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules isp-emails:send-due every minute through the UI-managed
 * scheduled_tasks table, so it can be paused in Settings. Each run emails the
 * ISPs set to automatic about outages that have lasted long enough; it does
 * nothing while ISP outage emails are switched off.
 */
return new class extends Migration
{
    private const COMMAND = 'isp-emails:send-due';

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
            'task_name' => 'Email ISPs about outages automatically',
            'command' => self::COMMAND,
            'cron_expression' => '* * * * *',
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
