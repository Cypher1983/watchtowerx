<?php

declare(strict_types=1);

use App\Jobs\SendCronJobAlertJob;
use App\Jobs\SendCronJobSuccessJob;
use App\Jobs\SendServerCronJobAlertJob;
use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->server = MonitoredSystem::factory()->create([
        'is_active' => true,
        'enable_beaconx_monitoring' => true,
        'api_token' => 'test-beacon-token-123',
    ]);

    $this->report = fn (array $extra = []) => $this->postJson('/v1/report', array_merge([
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
    ], $extra), ['X-Beacon-Token' => 'test-beacon-token-123']);
});

it('records the cron jobs in a report', function () {
    ($this->report)(['cron' => ['jobs' => [[
        'name' => 'backup',
        'status' => 'failed',
        'started_at' => '2026-12-09T02:00:00Z',
        'finished_at' => '2026-12-09T02:00:05Z',
        'duration_ms' => 5000,
        'exit_code' => 2,
        'last_success_at' => null,
        'hostname' => 'web-1',
        'schedule' => '0 2 * * *',
        'overdue' => false,
    ]]]])->assertOk();

    expect($this->server->cronJobs()->sole()->only(['name', 'status', 'exit_code']))
        ->toBe(['name' => 'backup', 'status' => 'failed', 'exit_code' => 2]);
});

it('accepts a report from an agent without cron jobs', function () {
    ($this->report)()->assertOk();

    expect($this->server->cronJobs()->count())->toBe(0);
    Queue::assertNotPushed(SendCronJobAlertJob::class);
});

it('queues the cron job alert check for the reported jobs', function () {
    ($this->report)(['cron' => ['jobs' => [['name' => 'backup'], ['name' => 'reports']]]])->assertOk();

    Queue::assertPushed(SendCronJobAlertJob::class, 1);
});

it('queues the success announcement only when a reported job asked for it', function () {
    ($this->report)(['cron' => ['jobs' => [['name' => 'backup']]]])->assertOk();

    Queue::assertNotPushed(SendCronJobSuccessJob::class);

    $this->server->cronJobs()->sole()->update(['notify_on_success' => true]);
    ($this->report)(['cron' => ['jobs' => [['name' => 'backup']]]])->assertOk();

    Queue::assertPushed(SendCronJobSuccessJob::class, 1);
});

it('queues one delayed alert per server for an app on an assigned server', function () {
    $this->server->update(['server_id' => Server::factory()->create()->id]);

    ($this->report)(['cron' => ['jobs' => [['name' => 'backup']]]])->assertOk();

    Queue::assertNotPushed(SendCronJobAlertJob::class);
    Queue::assertPushed(SendServerCronJobAlertJob::class, fn ($job) => $job->serverId === $this->server->server_id && $job->delay !== null);
});

it('keeps the report when the cron section is malformed', function () {
    ($this->report)(['cron' => 'not what BeaconX sends'])
        ->assertOk()
        ->assertJson(['status' => 'signal_received']);

    expect(HealthLog::where('monitored_system_id', $this->server->id)->count())->toBe(1)
        ->and($this->server->cronJobs()->count())->toBe(0);
});
