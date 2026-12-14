<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules releases:sync every day at 05:10 through the UI-managed
 * scheduled_tasks table, so release lines stay fresh for the runtime_version
 * and beaconx_version findings. A task added by hand already is left alone.
 */
return new class extends Migration
{
    private const TASK_NAME = 'Sync release lines (endoflife.date, BeaconX)';

    private const COMMAND = 'releases:sync';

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
            'cron_expression' => '10 5 * * *',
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
