<?php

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
// Schedule::command('email:monitor-ra-support-email')->everyMinute()->withoutOverlapping()->runInBackground();
// Schedule::command('email:monitor-sanral-email')->everyMinute()->withoutOverlapping()->runInBackground();

if (Schema::hasTable('scheduled_tasks')) {
    foreach (ScheduledTask::withTrashed()->where('is_enabled', true)->get() as $task) {
        $schedule = Schedule::command($task->command);
        // Parse cron expression
        if ($task->cron_expression) {
            $schedule->cron($task->cron_expression);
        }
        // Optional: handle options (e.g., withoutOverlapping, runInBackground, appendOutputTo)
        $options = $task->options ?? [];
        if (!empty($options['withoutOverlapping'])) {
            $schedule->withoutOverlapping();
        }
        if (!empty($options['runInBackground'])) {
            $schedule->runInBackground();
        }
        if (!empty($options['appendOutputTo'])) {
            $schedule->appendOutputTo($options['appendOutputTo']);
        }
    }
}
