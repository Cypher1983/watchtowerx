<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schedules health:rollup-hours at five past every hour through the UI-managed
 * scheduled_tasks table, so it can be paused in Settings. Each run rolls up the
 * finished hours of BeaconX reports not yet summarised, catching up on the last
 * 30 days a few days at a time after the first deploy.
 */
return new class extends Migration
{
    private const COMMAND = 'health:rollup-hours';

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
            'task_name' => 'Roll up hourly health summaries',
            'command' => self::COMMAND,
            'cron_expression' => '5 * * * *',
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
