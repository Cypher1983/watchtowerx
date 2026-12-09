<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\CronJobSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function cronJobEntry(array $overrides = []): array
{
    return array_merge([
        'name' => 'backup',
        'status' => 'success',
        'started_at' => '2026-12-09T02:00:00Z',
        'finished_at' => '2026-12-09T02:03:12Z',
        'duration_ms' => 192000,
        'exit_code' => 0,
        'last_success_at' => '2026-12-09T02:03:12Z',
        'hostname' => 'web-1',
        'schedule' => '0 2 * * *',
        'overdue' => false,
    ], $overrides);
}

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->sync = app(CronJobSyncService::class);
    $this->reportedAt = Carbon::parse('2026-12-09 10:00:00');
});

it('stores each reported job', function () {
    $synced = $this->sync->sync($this->system, ['jobs' => [cronJobEntry()]], $this->reportedAt);

    $job = $this->system->cronJobs()->sole();

    expect($synced)->toHaveCount(1)
        ->and($job->name)->toBe('backup')
        ->and($job->status)->toBe('success')
        ->and($job->started_at->toIso8601ZuluString())->toBe('2026-12-09T02:00:00Z')
        ->and($job->finished_at->toIso8601ZuluString())->toBe('2026-12-09T02:03:12Z')
        ->and($job->duration_ms)->toBe(192000)
        ->and($job->exit_code)->toBe(0)
        ->and($job->hostname)->toBe('web-1')
        ->and($job->schedule)->toBe('0 2 * * *')
        ->and($job->overdue)->toBeFalse()
        ->and($job->last_reported_at->equalTo($this->reportedAt))->toBeTrue();
});

it('replaces a job with its latest run', function () {
    $this->sync->sync($this->system, ['jobs' => [cronJobEntry()]], $this->reportedAt);
    $this->sync->sync($this->system, ['jobs' => [cronJobEntry(['status' => 'failed', 'exit_code' => 3])]], $this->reportedAt);

    $job = $this->system->cronJobs()->sole();

    expect($job->status)->toBe('failed')
        ->and($job->exit_code)->toBe(3);
});

it('keeps jobs missing from a later report', function () {
    $this->sync->sync($this->system, ['jobs' => [cronJobEntry(), cronJobEntry(['name' => 'reports'])]], $this->reportedAt);
    $this->sync->sync($this->system, ['jobs' => [cronJobEntry()]], $this->reportedAt->copy()->addMinute());

    expect($this->system->cronJobs()->orderBy('name')->pluck('last_reported_at', 'name')->map->toDateTimeString()->all())
        ->toBe(['backup' => '2026-12-09 10:01:00', 'reports' => '2026-12-09 10:00:00']);
});

it('keeps the jobs of each system apart', function () {
    $other = MonitoredSystem::factory()->create();

    $this->sync->sync($this->system, ['jobs' => [cronJobEntry()]], $this->reportedAt);
    $this->sync->sync($other, ['jobs' => [cronJobEntry(['status' => 'failed'])]], $this->reportedAt);

    expect($this->system->cronJobs()->sole()->status)->toBe('success')
        ->and($other->cronJobs()->sole()->status)->toBe('failed');
});

it('stores nothing without cron jobs in the report', function (mixed $cron) {
    expect($this->sync->sync($this->system, $cron, $this->reportedAt))->toBeEmpty()
        ->and($this->system->cronJobs()->count())->toBe(0);
})->with([
    'no cron key' => [null],
    'no jobs' => [['jobs' => []]],
    'jobs not a list' => [['jobs' => ['backup' => cronJobEntry()]]],
    'cron not an array' => ['backup'],
]);

it('skips entries without a usable name', function () {
    $this->sync->sync($this->system, ['jobs' => [
        cronJobEntry(['name' => '../etc']),
        cronJobEntry(['name' => 42]),
        'not an entry',
        cronJobEntry(['name' => 'reports']),
        cronJobEntry(['name' => 'reports', 'status' => 'failed']),
    ]], $this->reportedAt);

    expect($this->system->cronJobs()->pluck('status', 'name')->all())->toBe(['reports' => 'success']);
});

it('stores fields it cannot use as null', function () {
    $this->sync->sync($this->system, ['jobs' => [[
        'name' => 'backup',
        'status' => 'exploded',
        'started_at' => 'last tuesday-ish',
        'finished_at' => 12345,
        'duration_ms' => -5,
        'exit_code' => '1',
        'hostname' => ['web-1'],
        'schedule' => '',
        'overdue' => 'yes',
    ]]], $this->reportedAt);

    expect($this->system->cronJobs()->sole()->only([
        'status', 'started_at', 'finished_at', 'duration_ms', 'exit_code', 'hostname', 'schedule', 'overdue',
    ]))->toBe([
        'status' => null,
        'started_at' => null,
        'finished_at' => null,
        'duration_ms' => null,
        'exit_code' => null,
        'hostname' => null,
        'schedule' => null,
        'overdue' => null,
    ]);
});
