<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules expiry:check daily through the UI-managed scheduled_tasks table, so
 * it can be paused or retimed in Settings.
 */
return new class extends Migration
{
    private const COMMAND = 'expiry:check';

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
            'task_name' => 'Check certificate and domain expiry',
            'command' => self::COMMAND,
            'cron_expression' => '30 6 * * *',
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
