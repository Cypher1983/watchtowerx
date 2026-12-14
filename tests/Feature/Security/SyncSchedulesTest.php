<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('schedules the syncs the finding sources read from, daily', function (string $command, string $cron) {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain($command)
        ->and(ScheduledTask::where('command', $command)->sole()->cron_expression)->toBe($cron);
})->with([
    'package advisories' => ['advisories:sync', '0 5 * * *'],
    'release lines' => ['releases:sync', '10 5 * * *'],
]);

it('leaves a sync task added by hand alone', function (string $migration, string $command) {
    ScheduledTask::where('command', $command)->forceDelete();
    $mine = ScheduledTask::create(['task_name' => 'Mine', 'command' => $command, 'cron_expression' => '30 2 * * *', 'is_enabled' => true]);

    $schedule = require database_path("migrations/{$migration}.php");
    $schedule->up();

    expect(ScheduledTask::where('command', $command)->pluck('id')->all())->toBe([$mine->id]);

    $schedule->down();

    expect(ScheduledTask::whereKey($mine->id)->exists())->toBeTrue();
})->with([
    'package advisories' => ['2026_12_14_000003_schedule_advisories_sync', 'advisories:sync'],
    'release lines' => ['2026_12_14_000004_schedule_releases_sync', 'releases:sync'],
]);
