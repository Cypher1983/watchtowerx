<?php

use Cron\CronExpression;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use App\Models\ScheduledTask;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your console commands and
| scheduled tasks. Commands defined here will be registered automatically.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| Here you may define all of your scheduled tasks. These will be
| automatically registered with the application's scheduler.
|
*/
// Dynamically schedule tasks from the database, but only if the table exists

// Schedule::command('monitor:urls')->everyMinute()->withoutOverlapping()->runInBackground();
// Schedule::command('app:check-heartbeats')->everyMinute()->withoutOverlapping()->runInBackground();

// WatchTowerX's own heartbeat: a system task, not one users manage, so it is
// scheduled here rather than from scheduled_tasks (see SelfHealthService).
Schedule::command('self-health:beat')->everyMinute()->withoutOverlapping();

if (Schema::hasTable('scheduled_tasks')) {
    $tasks = ScheduledTask::where('is_enabled', true)->get();

    Log::info('Scheduler bootstrapped from database', ['task_count' => $tasks->count()]);

    foreach ($tasks as $task) {
        // Schedule::command() runs through the shell, so only exact allowlisted strings may reach it.
        if (! ScheduledTask::isAllowedCommand($task->command)) {
            Log::warning('Scheduled task skipped — command not allowlisted', [
                'id'      => $task->id,
                'command' => $task->command,
            ]);

            continue;
        }

        // One unparsable expression would make the scheduler throw and stop every task.
        if ($task->cron_expression && ! CronExpression::isValidExpression($task->cron_expression)) {
            Log::warning('Scheduled task skipped — invalid cron expression', [
                'id'   => $task->id,
                'cron' => $task->cron_expression,
            ]);

            continue;
        }

        $schedule = Schedule::command($task->command);

        if ($task->cron_expression) {
            $schedule->cron($task->cron_expression);
        }

        $options = $task->options ?? [];
        if (!empty($options['withoutOverlapping'])) {
            $schedule->withoutOverlapping();
        }
        if (!empty($options['runInBackground'])) {
            $schedule->runInBackground();
        }
        if ($outputLog = $task->outputLogPath()) {
            $schedule->appendOutputTo($outputLog);
        }

        Log::debug('Scheduled task registered', [
            'id'         => $task->id,
            'name'       => $task->task_name,
            'command'    => $task->command,
            'cron'       => $task->cron_expression,
            'options'    => $options,
        ]);
    }
} else {
    Log::warning('Scheduler skipped — scheduled_tasks table does not exist');
}
