<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\AgentSnapshotService;
use App\Services\MonitoredSystemServices\HealthLogPayloadSplitter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create(['is_active' => true]);
    $this->payload = (require __DIR__.'/../../Fixtures/health_payloads.php')['mysql agent'];
});

function slimHealthLog(MonitoredSystem $system, array $payload): HealthLog
{
    [$metrics, $snapshot] = app(AgentSnapshotService::class)->store($system, $payload, now());

    return HealthLog::factory()->create([
        'monitored_system_id' => $system->id,
        'meta_data' => $metrics,
        'agent_snapshot_id' => $snapshot->id,
    ]);
}

it('rebuilds the reported payload of a slimmed health log', function () {
    $log = slimHealthLog($this->system, $this->payload)->fresh();
    $splitter = app(HealthLogPayloadSplitter::class);
    $asStored = json_decode(json_encode($this->payload), true);

    expect($log->meta_data)->not->toHaveKey('runtime')
        ->and($splitter->normalize($log->fullMetaData()))->toBe($splitter->normalize($asStored));
});

it('returns meta_data unchanged for a row that was never slimmed', function () {
    $log = HealthLog::factory()->create([
        'monitored_system_id' => $this->system->id,
        'meta_data' => $this->payload,
        'agent_snapshot_id' => null,
    ])->fresh();

    expect($log->fullMetaData())->toEqual($this->payload);
});

it('shows agent facts from the snapshot on the site dashboard', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    slimHealthLog($this->system, $this->payload);

    $this->actingAs($admin)->get(route('monitored-sites.dashboard', $this->system->id))
        ->assertOk()
        ->assertInertia(function ($page) {
            $metrics = $page->toArray()['props']['systemMetrics'];

            expect($metrics['database']['driver'])->toBe('mysql')
                ->and($metrics['database']['connections_max'])->toBe(151)
                ->and($metrics['database']['latency_ms'])->toBe(1.2)
                ->and($metrics['cache']['driver'])->toBe('redis');
        });
});
