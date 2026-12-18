<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\User;
use App\Services\MonitoredSystemServices\AgentHealthService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $this->system = MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => true,
        'last_beacon_at' => '2026-12-18 11:59:00',
        'beacon_online' => true,
        'beacon_silence_threshold_minutes' => null,
    ]);
    $this->error = fn (array $attributes) => MonitoredSystemBeaconError::create([
        'monitored_system_id' => $this->system->id,
        'message' => 'x',
        'occurred_at' => now(),
        ...$attributes,
    ]);
    $this->health = fn (bool $details = false) => app(AgentHealthService::class)->forSystem($this->system->fresh(), now(), $details);
});

it('measures how often the agent reported in the last day', function () {
    foreach (['11:00:00', '11:01:00', '11:02:00', '11:10:00'] as $time) {
        $log = HealthLog::create(['monitored_system_id' => $this->system->id, 'cpu_usage' => 1, 'ram_usage' => 1, 'disk_usage' => 1, 'status' => 'healthy', 'meta_data' => []]);
        $log->forceFill(['created_at' => "2026-12-18 {$time}"])->save();
    }

    expect(($this->health)()['cadence'])->toBe([
        'hours' => 24,
        'reports' => 4,
        'median_interval_seconds' => 60,
        'longest_gap_seconds' => 480,
    ]);
});

it('lists silences of the last month and the one still open, counting confirmed ones', function () {
    ($this->error)(['type' => 'silence', 'consecutive_failures' => 3, 'occurred_at' => '2026-12-10 08:00:00', 'resolved_at' => '2026-12-10 08:45:00']);
    ($this->error)(['type' => 'silence', 'consecutive_failures' => 1, 'occurred_at' => '2026-12-12 08:00:00', 'resolved_at' => '2026-12-12 08:06:00']);
    ($this->error)(['type' => 'silence', 'consecutive_failures' => 2, 'occurred_at' => '2026-12-18 11:30:00', 'resolved_at' => null]);
    ($this->error)(['type' => 'silence', 'consecutive_failures' => 5, 'occurred_at' => '2026-10-01 08:00:00', 'resolved_at' => '2026-10-01 09:00:00']);

    $silences = ($this->health)()['silences'];

    expect($silences['total'])->toBe(3)
        ->and($silences['confirmed'])->toBe(2)
        ->and(array_column($silences['items'], 'seconds'))->toBe([1800, 360, 2700])
        ->and($silences['items'][0]['ended_at'])->toBeNull()
        ->and($silences['items'][1]['confirmed'])->toBeFalse();
});

it('lists rejected reports without their payload', function () {
    ($this->error)(['type' => 'validation_failure', 'message' => 'The system.ram field is required.', 'payload' => ['secret' => 'hunter2']]);
    ($this->error)(['type' => 'ingestion_failure', 'message' => 'SQLSTATE[22003]: Numeric value out of range', 'occurred_at' => now()->subHour()]);
    ($this->error)(['type' => 'validation_failure', 'occurred_at' => now()->subDays(40)]);

    $rejected = ($this->health)()['rejected'];

    expect($rejected['total'])->toBe(2)
        ->and($rejected['by_type'])->toBe(['validation_failure' => 1, 'ingestion_failure' => 1])
        ->and($rejected['items'][0]['message'])->toBe('The system.ram field is required.')
        ->and(json_encode($rejected))->not->toContain('hunter2');
});

it('shows why a report could not be stored only to those who may edit the site', function () {
    ($this->error)(['type' => 'ingestion_failure', 'message' => 'SQLSTATE[22003]: Numeric value out of range']);

    expect(($this->health)(false)['rejected']['items'][0]['message'])->toBe(AgentHealthService::INGESTION_SUMMARY)
        ->and(($this->health)(true)['rejected']['items'][0]['message'])->toContain('SQLSTATE');
});

it('reports the agent version and its silence threshold', function () {
    $this->system->update(['beacon_silence_threshold_minutes' => 12]);

    $health = ($this->health)();

    expect($health['enabled'])->toBeTrue()
        ->and($health['silence_threshold_minutes'])->toBe(12)
        ->and($health['version'])->toBeNull()
        ->and($health['last_beacon_at'])->toBe(Carbon::parse('2026-12-18 11:59:00')->toIso8601String());
});

it('gives the site page the agent health as a deferred prop, with details for editors only', function () {
    $this->seed(RolePermissionSeeder::class);
    ($this->error)(['type' => 'ingestion_failure', 'message' => 'SQLSTATE[22003]']);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $reader = tap(User::factory()->create())->givePermissionTo('view monitored systems');

    $this->actingAs($admin)->get(route('monitored-sites.show', $this->system))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('agentHealth')
            ->loadDeferredProps('agent', fn (Assert $reload) => $reload->where('agentHealth.rejected.items.0.message', 'SQLSTATE[22003]')));

    $this->actingAs($reader)->get(route('monitored-sites.show', $this->system))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps('agent', fn (Assert $reload) => $reload->where('agentHealth.rejected.items.0.message', AgentHealthService::INGESTION_SUMMARY)));
});
