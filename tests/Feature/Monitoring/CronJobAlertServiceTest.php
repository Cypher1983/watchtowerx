<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Services\MonitoredSystemServices\CronJobAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->alerts = app(CronJobAlertService::class);

    // Report the job's state, as a beacon would, and return what gets alerted
    $this->report = function (array $state): array {
        $job = $this->system->cronJobs()->updateOrCreate(['name' => 'backup'], array_merge([
            'status' => 'success',
            'started_at' => '2026-12-09 02:00:00',
            'exit_code' => 0,
            'overdue' => false,
            'last_reported_at' => now(),
        ], $state));

        $changes = $this->alerts->claimChanges([$job->fresh()]);

        return [
            'problems' => $changes['problems']->pluck('name')->all(),
            'recovered' => $changes['recovered']->pluck('name')->all(),
        ];
    };
});

it('alerts nothing for a healthy job', function () {
    expect(($this->report)([]))->toBe(['problems' => [], 'recovered' => []]);
});

it('alerts a failed run once', function () {
    $failed = ['status' => 'failed', 'exit_code' => 2];

    expect(($this->report)($failed)['problems'])->toBe(['backup'])
        ->and(($this->report)($failed)['problems'])->toBe([]);
});

it('alerts every failed run', function () {
    ($this->report)(['status' => 'failed']);

    expect(($this->report)(['status' => 'failed', 'started_at' => '2026-12-10 02:00:00'])['problems'])
        ->toBe(['backup']);
});

it('alerts an interrupted run', function () {
    expect(($this->report)(['status' => 'interrupted'])['problems'])->toBe(['backup']);
});

it('alerts a missed schedule once until the job runs again', function () {
    $overdue = ['overdue' => true];

    expect(($this->report)($overdue)['problems'])->toBe(['backup'])
        ->and(($this->report)($overdue)['problems'])->toBe([])
        ->and(($this->report)(['overdue' => false, 'started_at' => '2026-12-10 02:00:00'])['recovered'])->toBe(['backup'])
        ->and(($this->report)(['overdue' => true, 'started_at' => '2026-12-10 02:00:00'])['problems'])->toBe(['backup']);
});

it('alerts a configured job that has never run as overdue', function () {
    expect(($this->report)(['status' => null, 'started_at' => null, 'overdue' => true])['problems'])
        ->toBe(['backup']);
});

it('announces the recovery of an alerted job', function () {
    ($this->report)(['status' => 'failed']);

    expect(($this->report)(['started_at' => '2026-12-10 02:00:00']))
        ->toBe(['problems' => [], 'recovered' => ['backup']])
        ->and(($this->report)(['started_at' => '2026-12-10 02:00:00'])['recovered'])->toBe([]);
});

it('waits for a running job to finish', function () {
    ($this->report)(['status' => 'failed']);

    expect(($this->report)(['status' => 'running', 'started_at' => '2026-12-10 02:00:00']))
        ->toBe(['problems' => [], 'recovered' => []]);
});

it('alerts a change only once across concurrent workers', function () {
    $job = $this->system->cronJobs()->create([
        'name' => 'backup', 'status' => 'failed', 'started_at' => '2026-12-09 02:00:00', 'last_reported_at' => now(),
    ]);

    // Two workers load the same row before either claims it
    $first = $job->fresh();
    $second = $job->fresh();

    expect($this->alerts->claimChanges([$first])['problems'])->toHaveCount(1)
        ->and($this->alerts->claimChanges([$second])['problems'])->toHaveCount(0);
});

it('describes what went wrong', function (array $state, string $description) {
    expect($this->alerts->describe(new MonitoredSystemCronJob($state)))->toBe($description);
})->with([
    'failed with exit code' => [['status' => 'failed', 'exit_code' => 2], 'failed (exit code 2)'],
    'failed' => [['status' => 'failed'], 'failed'],
    'interrupted' => [['status' => 'interrupted'], 'interrupted before it finished'],
    'overdue' => [['status' => 'success', 'overdue' => true, 'schedule' => '0 2 * * *'], 'missed its schedule (0 2 * * *)'],
    'fine' => [['status' => 'success'], 'ok'],
]);
