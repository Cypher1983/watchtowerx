<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules security:evaluate every hour at quarter past through the
 * UI-managed scheduled_tasks table, so it can be paused or retimed in Settings.
 */
return new class extends Migration
{
    private const COMMAND = 'security:evaluate';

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
            'task_name' => 'Evaluate security findings',
            'command' => self::COMMAND,
            'cron_expression' => '15 * * * *',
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
