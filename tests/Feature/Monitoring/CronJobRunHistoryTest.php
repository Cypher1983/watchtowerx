<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJobDay;
use App\Models\MonitoredSystemCronJobRun;
use App\Models\User;
use App\Services\MonitoredSystemServices\CronJobHistoryService;
use App\Services\MonitoredSystemServices\CronJobSyncService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00', config('app.timezone')));
    $this->system = MonitoredSystem::factory()->create();
    // Report one job's latest run, as a beacon would; times in UTC like BeaconX
    $this->report = function (array $job, array $runs = []): void {
        $cron = ['jobs' => [array_merge([
            'name' => 'backup',
            'status' => 'success',
            'started_at' => '2026-12-18T02:00:00Z',
            'duration_ms' => 1000,
            'exit_code' => 0,
            'schedule' => '0 2 * * *',
        ], $job)]];

        if ($runs !== []) {
            $cron['runs'] = $runs;
        }

        app(CronJobSyncService::class)->sync($this->system, $cron, now());
    };
});

it('records a run once however many beacons report it', function () {
    ($this->report)([]);
    ($this->report)([]);

    expect(MonitoredSystemCronJobRun::sole()->only(['job_name', 'status', 'duration_ms', 'exit_code']))
        ->toBe(['job_name' => 'backup', 'status' => 'success', 'duration_ms' => 1000, 'exit_code' => 0]);
});

it('waits for a running job to finish', function () {
    ($this->report)(['status' => 'running', 'duration_ms' => null, 'exit_code' => null]);

    expect(MonitoredSystemCronJobRun::count())->toBe(0);

    ($this->report)(['status' => 'failed', 'exit_code' => 2]);

    expect(MonitoredSystemCronJobRun::sole()->status)->toBe('failed');
});

it('skips a run older than one already recorded', function () {
    ($this->report)(['started_at' => '2026-12-18T02:00:00Z']);
    ($this->report)(['started_at' => '2026-12-17T02:00:00Z']);

    expect(MonitoredSystemCronJobRun::count())->toBe(1);
});

it('counts a frequent job\'s successes per day but keeps its failures', function () {
    $frequent = ['name' => 'sync', 'schedule' => '*/5 * * * *'];

    ($this->report)($frequent + ['started_at' => '2026-12-18T08:00:00Z', 'duration_ms' => 400]);
    ($this->report)($frequent + ['started_at' => '2026-12-18T08:05:00Z', 'duration_ms' => 900]);
    ($this->report)($frequent + ['started_at' => '2026-12-18T08:10:00Z', 'status' => 'failed', 'exit_code' => 1]);

    $day = MonitoredSystemCronJobDay::sole();

    expect($day->only(['job_name', 'successes', 'total_duration_ms', 'shortest_ms', 'longest_ms']))
        ->toBe(['job_name' => 'sync', 'successes' => 2, 'total_duration_ms' => 1300, 'shortest_ms' => 400, 'longest_ms' => 900])
        ->and(MonitoredSystemCronJobRun::sole()->status)->toBe('failed');
});

it('treats a job without a schedule as frequent when it ran within the hour', function () {
    $job = ['name' => 'poll', 'schedule' => null];

    ($this->report)($job + ['started_at' => '2026-12-18T08:00:00Z']);
    ($this->report)($job + ['started_at' => '2026-12-18T08:20:00Z']);

    expect(MonitoredSystemCronJobRun::count())->toBe(1)
        ->and(MonitoredSystemCronJobDay::sole()->successes)->toBe(1);
});

it('records every run listed since the last report', function () {
    ($this->report)(['started_at' => '2026-12-18T04:00:00Z', 'schedule' => '0 * * * *'], [
        ['name' => 'backup', 'status' => 'success', 'started_at' => '2026-12-18T02:00:00Z', 'duration_ms' => 10],
        ['name' => 'backup', 'status' => 'failed', 'started_at' => '2026-12-18T03:00:00Z', 'exit_code' => 1],
        ['name' => 'unknown', 'status' => 'success', 'started_at' => '2026-12-18T03:30:00Z'],
        ['name' => '../bad', 'status' => 'success', 'started_at' => '2026-12-18T03:40:00Z'],
        'not a run',
    ]);

    expect(MonitoredSystemCronJobRun::orderBy('started_at')->pluck('status')->all())->toBe(['success', 'failed', 'success']);
});

it('gives each job a strip of days and its success rates', function () {
    MonitoredSystemCronJobRun::create(['monitored_system_id' => $this->system->id, 'job_name' => 'backup', 'status' => 'success', 'started_at' => '2026-12-18 02:00:00']);
    MonitoredSystemCronJobRun::create(['monitored_system_id' => $this->system->id, 'job_name' => 'backup', 'status' => 'failed', 'started_at' => '2026-12-16 02:00:00']);
    MonitoredSystemCronJobRun::create(['monitored_system_id' => $this->system->id, 'job_name' => 'backup', 'status' => 'success', 'started_at' => '2026-12-01 02:00:00']);
    MonitoredSystemCronJobDay::create(['monitored_system_id' => $this->system->id, 'job_name' => 'backup', 'date' => '2026-12-17', 'successes' => 2, 'total_duration_ms' => 0]);

    $history = app(CronJobHistoryService::class)->forSystem($this->system, now())['backup'];

    expect($history['days'])->toHaveCount(14)
        ->and(array_slice($history['days'], -3))->toBe([
            ['date' => '2026-12-16', 'successes' => 0, 'failures' => 1],
            ['date' => '2026-12-17', 'successes' => 2, 'failures' => 0],
            ['date' => '2026-12-18', 'successes' => 1, 'failures' => 0],
        ])
        ->and($history['rates'])->toBe([7 => 75.0, 30 => 80.0]);
});

it('shows the history on the site page\'s cron jobs', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    ($this->report)([]);

    $this->actingAs($admin)
        ->get(route('monitored-sites.show', $this->system))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cronJobs.0.name', 'backup')
            ->where('cronJobs.0.history.rates.7', 100)
            ->has('cronJobs.0.history.days', 14));
});
