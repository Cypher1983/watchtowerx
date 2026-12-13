<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules alerts:escalate every minute through the UI-managed scheduled_tasks
 * table, so it can be paused in Settings. Each run pages the people on call about
 * outages left unacknowledged past their environment's limit.
 */
return new class extends Migration
{
    private const COMMAND = 'alerts:escalate';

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
            'task_name' => 'Escalate unacknowledged outages',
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
