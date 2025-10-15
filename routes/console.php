<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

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

// Monitor URLs every 5 minutes
Schedule::command('monitor:urls')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/monitor.log'));

// Monitor RASupport email every 5 minutes
Schedule::command('email:monitor-ra-support-email')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/monitor.log'));

// Monitor Sanral email every 5 minutes
Schedule::command('email:monitor-sanral-email')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/monitor.log'));

// Clean up old logs weekly
Schedule::command('log:clear')
    ->weekly()
    ->sundays()
    ->at('02:00');
