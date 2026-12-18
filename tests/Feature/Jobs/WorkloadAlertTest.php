<?php

declare(strict_types=1);

use App\Jobs\SendWorkloadAlertJob;
use App\Mail\WorkloadAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    Mail::fake();

    $this->messages = [];
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')
        ->andReturnUsing(function ($config, $message) {
            $this->messages[] = $message;

            return ['success' => true];
        }));
    $this->partialMock(AlertContactService::class, fn ($mock) => $mock
        ->shouldReceive('getRecipientsForSystem')->andReturn(collect(['ops@example.com'])));

    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Payroll', 'is_active' => true, 'beacon_alerts_enabled' => true,
    ]);

    // Run the alert job for one beacon's figures, healthy unless overridden
    $this->report = function (array $report = []): void {
        dispatch_sync(new SendWorkloadAlertJob($this->site, array_replace([
            'database' => ['status' => 'healthy', 'connections_used_pct' => 20],
            'pending_jobs' => 0,
            'failed_jobs' => 0,
        ], $report)));
    };
});

it('stays quiet while the queue and database are fine', function () {
    ($this->report)();
    ($this->report)();

    expect($this->messages)->toBe([])
        ->and(Alert::count())->toBe(0);
    Mail::assertNothingSent();
});

it('alerts once when the database cannot be reached, and once when it is back', function () {
    ($this->report)(['database' => ['status' => 'unhealthy', 'error' => 'SQLSTATE[HY000] [2002] secret-host']]);
    ($this->report)(['database' => ['status' => 'unhealthy', 'error' => 'SQLSTATE[HY000] [2002] secret-host']]);
    ($this->report)();
    ($this->report)();

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[0])->toContain('Queue and Database Alert')
        ->toContain('The app cannot reach its database')
        ->not->toContain('secret-host')
        ->and($this->messages[1])->toContain('Queue and Database Recovered')
        ->toContain('The database is reachable again')
        ->and(Alert::orderBy('id')->pluck('alert_type')->all())->toBe(['Warning', 'Info']);

    Mail::assertSent(WorkloadAlert::class, fn (WorkloadAlert $mail) => $mail->hasTo('ops@example.com')
        && $mail->problems === ['the app cannot reach its database']);
});

it('alerts on database connections running out, clearing only well below the line', function () {
    ($this->report)(['database' => ['status' => 'healthy', 'connections_used_pct' => 92.5]]);
    ($this->report)(['database' => ['status' => 'healthy', 'connections_used_pct' => 85]]);
    ($this->report)(['database' => ['status' => 'healthy', 'connections_used_pct' => 95]]);

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toContain('92\\.5% of database connections in use');

    ($this->report)(['database' => ['status' => 'healthy', 'connections_used_pct' => 40]]);

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[1])->toContain('Database connections are back to normal');
});

it('does not take an unreachable database as connections back to normal', function () {
    ($this->report)(['database' => ['status' => 'healthy', 'connections_used_pct' => 95]]);
    ($this->report)(['database' => ['status' => 'unhealthy', 'connections_used_pct' => null]]);

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[1])->toContain('cannot reach its database')
        ->not->toContain('back to normal');
});

it('alerts on a queue backlog and when it has caught up', function () {
    ($this->report)(['pending_jobs' => 1500]);
    ($this->report)(['pending_jobs' => 700]);
    ($this->report)(['pending_jobs' => 10]);

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[0])->toContain('1,500 jobs waiting in the queue')
        ->and($this->messages[1])->toContain('The queue has caught up');
});

it('alerts on new failed jobs but not on those that failed before the first report', function () {
    ($this->report)(['failed_jobs' => 40]);
    ($this->report)(['failed_jobs' => 43]);

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toContain('3 new failed jobs \\(43 in total\\)');
});

it('alerts on new failed jobs at most once an hour', function () {
    ($this->report)(['failed_jobs' => 0]);
    ($this->report)(['failed_jobs' => 1]);
    ($this->report)(['failed_jobs' => 2]);

    $this->travel(61)->minutes();
    ($this->report)(['failed_jobs' => 3]);

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[0])->toContain('1 new failed job \\(1 in total\\)');
});

it('claims changes but sends nothing while beacon alerts are off', function () {
    $this->site->update(['beacon_alerts_enabled' => false]);

    ($this->report)(['pending_jobs' => 1500]);
    $this->site->update(['beacon_alerts_enabled' => true]);
    ($this->report)(['pending_jobs' => 1500]);

    expect($this->messages)->toBe([]);
});

it('sends nothing for an inactive site', function () {
    $this->site->update(['is_active' => false]);

    ($this->report)(['database' => ['status' => 'unhealthy']]);

    expect($this->messages)->toBe([]);
});

it('queues the check with every beacon', function () {
    Queue::fake();
    $this->site->update(['enable_beaconx_monitoring' => true, 'api_token' => 'test-beacon-token-123']);

    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
        'workload' => ['failed_jobs' => 2, 'pending_jobs' => 5],
        'database' => ['status' => 'healthy', 'connections_used_pct' => 12],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    Queue::assertPushed(SendWorkloadAlertJob::class);
});
