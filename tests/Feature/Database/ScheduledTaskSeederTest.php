<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Database\Seeders\ScheduledTaskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds only tasks the scheduler is allowed to run', function () {
    ScheduledTask::query()->forceDelete();

    $this->seed(ScheduledTaskSeeder::class);

    expect(ScheduledTask::pluck('command')->all())
        ->each->toBeIn(ScheduledTask::ALLOWED_COMMANDS)
        ->and(ScheduledTask::where('command', 'email:monitor-mailboxes')->sole()->is_enabled)->toBeFalse();
});
