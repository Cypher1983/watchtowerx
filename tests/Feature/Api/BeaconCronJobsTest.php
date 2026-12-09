<?php

declare(strict_types=1);

use App\Jobs\SendCronJobAlertJob;
use App\Models\HealthLog;
use App\Models\MonitoredSystem;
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

it('keeps the report when the cron section is malformed', function () {
    ($this->report)(['cron' => 'not what BeaconX sends'])
        ->assertOk()
        ->assertJson(['status' => 'signal_received']);

    expect(HealthLog::where('monitored_system_id', $this->server->id)->count())->toBe(1)
        ->and($this->server->cronJobs()->count())->toBe(0);
});
