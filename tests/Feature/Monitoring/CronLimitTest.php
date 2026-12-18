<?php

declare(strict_types=1);

use App\Jobs\SendCronLimitAlertJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemCronJobEvent;
use App\Models\MonitoredSystemCronJobRun;
use App\Models\ScheduledTask;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\CronLimitService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00', config('app.timezone')));
    Queue::fake();
    $this->system = MonitoredSystem::factory()->create(['is_active' => true]);
    $this->job = function (array $attributes = []): MonitoredSystemCronJob {
        return MonitoredSystemCronJob::create(array_merge([
            'monitored_system_id' => $this->system->id,
            'name' => 'backup:run',
            'status' => 'success',
            'started_at' => now()->subHours(2),
            'duration_ms' => 60_000,
            'last_success_at' => now()->subHours(2),
            'last_reported_at' => now(),
        ], $attributes));
    };
    $this->check = fn (): int => app(CronLimitService::class)->check(now());
    $this->problems = function (): array {
        $problems = [];
        Queue::assertPushed(SendCronLimitAlertJob::class, function (SendCronLimitAlertJob $job) use (&$problems) {
            $problems[] = (fn () => [$this->problems, $this->recovered])->call($job);

            return true;
        });

        return $problems;
    };
});

it('alerts a job that has not succeeded within its limit once', function () {
    ($this->job)(['must_succeed_within_hours' => 26, 'last_success_at' => now()->subHours(30)]);

    expect(($this->check)())->toBe(1)
        ->and(($this->check)())->toBe(0);

    expect(($this->problems)())->toBe([[
        [['name' => 'backup:run', 'description' => 'has not succeeded for 30 h (limit 26 h)']],
        [],
    ]]);
    expect(MonitoredSystemCronJobEvent::sole()->type)->toBe('not_succeeded');
});

it('leaves a job alone within its limit or without one', function () {
    ($this->job)(['must_succeed_within_hours' => 26, 'last_success_at' => now()->subHours(20)]);
    ($this->job)(['name' => 'other', 'last_success_at' => now()->subDays(10)]);

    expect(($this->check)())->toBe(0);
    Queue::assertNothingPushed();
});

it('counts from when a job that never succeeded was first reported', function () {
    $job = ($this->job)(['must_succeed_within_hours' => 2, 'status' => 'failed', 'last_success_at' => null]);
    $job->forceFill(['created_at' => now()->subHours(3)])->save();

    ($this->check)();

    expect(($this->problems)()[0][0][0]['description'])->toBe('has not succeeded since it was first reported (limit 2 h)');
});

it('says once when a late job succeeds again', function () {
    $job = ($this->job)(['must_succeed_within_hours' => 26, 'last_success_at' => now()->subHours(30)]);
    ($this->check)();

    $job->update(['last_success_at' => now()]);
    ($this->check)();
    ($this->check)();

    Queue::assertPushed(SendCronLimitAlertJob::class, 2);
    expect(($this->problems)()[1])->toBe([[], ['backup:run']])
        ->and(MonitoredSystemCronJobEvent::pluck('type')->all())->toBe(['not_succeeded', 'recovered']);
});

it('forgets the alert quietly when the limit is removed', function () {
    $job = ($this->job)(['must_succeed_within_hours' => 26, 'last_success_at' => now()->subHours(30)]);
    ($this->check)();

    $job->update(['must_succeed_within_hours' => null]);
    ($this->check)();

    Queue::assertPushed(SendCronLimitAlertJob::class, 1);
    expect($job->fresh()->must_succeed_alerted_at)->toBeNull();
});

it('records a muted job without alerting it', function () {
    ($this->job)(['must_succeed_within_hours' => 26, 'last_success_at' => now()->subHours(30), 'muted' => true]);

    expect(($this->check)())->toBe(0);
    Queue::assertNothingPushed();
    expect(MonitoredSystemCronJobEvent::sole()->type)->toBe('not_succeeded');
});

it('alerts a run still going past its longest allowed time once', function () {
    ($this->job)(['status' => 'running', 'started_at' => now()->subMinutes(45), 'duration_ms' => null, 'max_run_minutes' => 30]);

    ($this->check)();
    ($this->check)();

    expect(($this->problems)())->toBe([[
        [['name' => 'backup:run', 'description' => 'still running after 45 min (limit 30 min)']],
        [],
    ]]);
});

it('does not alert a stuck run again once it finishes slow', function () {
    $job = ($this->job)(['status' => 'running', 'started_at' => now()->subMinutes(45), 'duration_ms' => null, 'max_run_minutes' => 30]);
    ($this->check)();

    $job->update(['status' => 'success', 'duration_ms' => 50 * 60_000]);
    ($this->check)();

    Queue::assertPushed(SendCronLimitAlertJob::class, 1);
});

it('alerts a run three times longer than usual', function () {
    foreach (range(1, 5) as $day) {
        MonitoredSystemCronJobRun::create([
            'monitored_system_id' => $this->system->id,
            'job_name' => 'backup:run',
            'status' => 'success',
            'started_at' => now()->subDays($day),
            'finished_at' => now()->subDays($day)->addMinutes(10),
            'duration_ms' => 10 * 60_000,
        ]);
    }
    ($this->job)(['duration_ms' => 35 * 60_000]);

    ($this->check)();

    expect(($this->problems)()[0][0][0]['description'])->toBe('took 35 min (usually 10 min)');
});

it('needs enough history before judging a run against the usual time', function () {
    MonitoredSystemCronJobRun::create([
        'monitored_system_id' => $this->system->id,
        'job_name' => 'backup:run',
        'status' => 'success',
        'started_at' => now()->subDay(),
        'finished_at' => now()->subDay()->addMinute(),
        'duration_ms' => 60_000,
    ]);
    ($this->job)(['duration_ms' => 30 * 60_000]);

    expect(($this->check)())->toBe(0);
});

it('skips inactive systems', function () {
    $this->system->update(['is_active' => false]);
    ($this->job)(['must_succeed_within_hours' => 1, 'last_success_at' => now()->subDays(2)]);

    expect(($this->check)())->toBe(0);
});

it('runs from the scheduler allowlist', function () {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain('cron:check-limits');

    $this->artisan('cron:check-limits')->assertSuccessful();
});

it('sends nothing while beacon alerts are off for the system', function () {
    $this->system->update(['beacon_alerts_enabled' => false]);

    (new SendCronLimitAlertJob($this->system, [['name' => 'backup:run', 'description' => 'took 35 min (usually 10 min)']], []))
        ->handle(app(TelegramService::class), app(AlertContactService::class), app(AlertChannelResolver::class), app(AlertPolicy::class));

    expect(Alert::count())->toBe(0);
});
