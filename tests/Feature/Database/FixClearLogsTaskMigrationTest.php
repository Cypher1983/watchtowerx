<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('points the Clear Logs task at the real, allowlisted logs:clear command', function () {
    $task = ScheduledTask::create([
        'task_name' => 'Clear Logs', 'command' => 'log:clear', 'cron_expression' => '0 2 * * 0', 'is_enabled' => false,
    ]);

    $migration = require database_path('migrations/2026_11_20_000008_fix_clear_logs_task_command.php');
    $migration->up();

    expect($task->fresh())
        ->command->toBe('logs:clear')
        ->is_enabled->toBeFalse()
        ->and(ScheduledTask::ALLOWED_COMMANDS)->toContain('logs:clear');
});
