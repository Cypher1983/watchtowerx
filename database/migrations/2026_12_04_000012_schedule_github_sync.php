<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules github:sync every 5 minutes through the UI-managed scheduled_tasks
 * table. It starts disabled: an admin turns it on in Settings once the GitHub
 * App is connected.
 */
return new class extends Migration
{
    private const COMMAND = 'github:sync';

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
            'task_name' => 'Sync GitHub data',
            'command' => self::COMMAND,
            'cron_expression' => '*/5 * * * *',
            'is_enabled' => false,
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
