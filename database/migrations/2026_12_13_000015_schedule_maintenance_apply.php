<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules maintenance:apply every minute through the UI-managed
 * scheduled_tasks table, so it can be paused in Settings. Each run opens the
 * recurring maintenance windows that are due.
 */
return new class extends Migration
{
    private const COMMAND = 'maintenance:apply';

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
            'task_name' => 'Open recurring maintenance windows',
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
