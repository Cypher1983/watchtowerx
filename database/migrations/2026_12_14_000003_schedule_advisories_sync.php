<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules advisories:sync every day at 05:00 through the UI-managed
 * scheduled_tasks table, so package advisories stay fresh for the
 * composer_advisory findings. A task added by hand already is left alone.
 */
return new class extends Migration
{
    private const TASK_NAME = 'Sync package advisories from Packagist';

    private const COMMAND = 'advisories:sync';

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
            'task_name' => self::TASK_NAME,
            'command' => self::COMMAND,
            'cron_expression' => '0 5 * * *',
            'is_enabled' => true,
            'options' => json_encode(['withoutOverlapping' => true, 'runInBackground' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('scheduled_tasks')->where('command', self::COMMAND)->where('task_name', self::TASK_NAME)->delete();
    }
};
