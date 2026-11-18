<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function registeredScheduleCommands(): array
{
    $scheduler = app(Schedule::class);

    // Drop events registered during app boot, then re-run the DB-driven bootstrap
    // in its own scope (the route file assigns its own $schedule variable).
    (fn () => $this->events = [])->call($scheduler);
    (static function (): void {
        require base_path('routes/console.php');
    })();

    return collect($scheduler->events())
        ->map(fn ($event) => $event->command)
        ->all();
}

it('registers enabled allowlisted tasks', function () {
    ScheduledTask::create([
        'task_name' => 'Monitor URLs',
        'command' => 'monitor:urls',
        'cron_expression' => '*/5 * * * *',
        'is_enabled' => true,
    ]);

    expect(implode("\n", registeredScheduleCommands()))->toContain('monitor:urls');
});

it('does not register soft-deleted tasks', function () {
    $task = ScheduledTask::create([
        'task_name' => 'Heartbeats',
        'command' => 'app:check-heartbeats',
        'cron_expression' => '*/2 * * * *',
        'is_enabled' => true,
    ]);
    $task->delete();

    expect(implode("\n", registeredScheduleCommands()))->not->toContain('app:check-heartbeats');
});

it('does not register tasks whose command is not allowlisted', function () {
    ScheduledTask::create([
        'task_name' => 'Injected',
        'command' => 'monitor:urls; touch pwned',
        'cron_expression' => '* * * * *',
        'is_enabled' => true,
    ]);

    expect(implode("\n", registeredScheduleCommands()))->not->toContain('pwned');
});
