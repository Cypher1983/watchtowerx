<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use App\Services\MonitoredSystemServices\AgentSnapshotService;
use App\Services\MonitoredSystemServices\HealthLogPayloadSplitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->payloads = require __DIR__.'/../../Fixtures/health_payloads.php';
    $this->system = MonitoredSystem::factory()->create();
});

function legacyHealthLog(MonitoredSystem $system, array $payload, string $at = '2026-08-01 10:00:00'): HealthLog
{
    return HealthLog::factory()->create([
        'monitored_system_id' => $system->id,
        'meta_data' => $payload,
        'agent_snapshot_id' => null,
        'created_at' => Carbon::parse($at),
        'updated_at' => Carbon::parse($at),
    ]);
}

/** @return array<int, string> */
function rawMetaData(): array
{
    return HealthLog::orderBy('id')->get()->mapWithKeys(fn (HealthLog $log) => [$log->id => $log->getRawOriginal('meta_data')])->all();
}

it('slims legacy rows losslessly and leaves their timestamps alone', function () {
    $logs = collect($this->payloads)->map(fn ($payload) => legacyHealthLog($this->system, $payload));
    $originals = $logs->mapWithKeys(fn (HealthLog $log) => [$log->id => $log->fresh()->meta_data]);
    $splitter = app(HealthLogPayloadSplitter::class);

    $this->artisan('health-logs:slim')->assertSuccessful();

    foreach (HealthLog::with('agentSnapshot')->get() as $log) {
        expect($log->agent_snapshot_id)->not->toBeNull()
            ->and($log->meta_data)->not->toHaveKey('runtime')
            ->and($splitter->normalize($log->fullMetaData()))->toBe($splitter->normalize($originals[$log->id]))
            ->and($log->updated_at->toDateTimeString())->toBe('2026-08-01 10:00:00');
    }
    expect(HealthLog::count())->toBe(3);
});

it('changes nothing on a dry run', function () {
    legacyHealthLog($this->system, $this->payloads['mssql agent']);
    $before = rawMetaData();

    $this->artisan('health-logs:slim --dry-run')
        ->expectsOutputToContain('DRY RUN (rolled back): 1 rows verified')
        ->assertSuccessful();

    expect(rawMetaData())->toBe($before)
        ->and(HealthLog::whereNotNull('agent_snapshot_id')->exists())->toBeFalse()
        ->and(MonitoredSystemAgentSnapshot::count())->toBe(0);
});

it('is idempotent', function () {
    legacyHealthLog($this->system, $this->payloads['mysql agent']);

    $this->artisan('health-logs:slim')->assertSuccessful();
    $afterFirst = rawMetaData();

    $this->artisan('health-logs:slim')->expectsOutputToContain('0 rows verified')->assertSuccessful();

    expect(rawMetaData())->toBe($afterFirst)
        ->and(MonitoredSystemAgentSnapshot::count())->toBe(1);
});

it('resumes after --from-id', function () {
    $first = legacyHealthLog($this->system, $this->payloads['mysql agent']);
    $second = legacyHealthLog($this->system, $this->payloads['mysql agent']);

    $this->artisan('health-logs:slim', ['--from-id' => $first->id])->assertSuccessful();

    expect($first->fresh()->agent_snapshot_id)->toBeNull()
        ->and($second->fresh()->agent_snapshot_id)->not->toBeNull();
});

it('works across several chunks', function () {
    foreach (range(1, 5) as $i) {
        legacyHealthLog($this->system, $this->payloads['mysql agent']);
    }

    $this->artisan('health-logs:slim --chunk=2')->expectsOutputToContain('5 rows verified')->assertSuccessful();

    expect(HealthLog::whereNull('agent_snapshot_id')->count())->toBe(0);
});

it('limits the backfill to one system with --system', function () {
    $other = MonitoredSystem::factory()->create();
    $mine = legacyHealthLog($this->system, $this->payloads['mysql agent']);
    $theirs = legacyHealthLog($other, $this->payloads['mysql agent']);

    $this->artisan('health-logs:slim', ['--system' => $this->system->id])->assertSuccessful();

    expect($mine->fresh()->agent_snapshot_id)->not->toBeNull()
        ->and($theirs->fresh()->agent_snapshot_id)->toBeNull();
});

it('slims history of soft-deleted systems too', function () {
    $log = legacyHealthLog($this->system, $this->payloads['mysql agent']);
    $this->system->delete();

    $this->artisan('health-logs:slim')->assertSuccessful();

    expect($log->fresh()->agent_snapshot_id)->not->toBeNull();
});

it('records when each set of agent facts was first and last seen', function () {
    legacyHealthLog($this->system, $this->payloads['mysql agent'], '2026-07-01 00:00:00');
    legacyHealthLog($this->system, $this->payloads['mysql agent'], '2026-07-03 12:00:00');

    $this->artisan('health-logs:slim')->assertSuccessful();

    $snapshot = MonitoredSystemAgentSnapshot::sole();
    expect($snapshot->first_seen_at->toDateTimeString())->toBe('2026-07-01 00:00:00')
        ->and($snapshot->last_seen_at->toDateTimeString())->toBe('2026-07-03 12:00:00');
});

it('aborts and rolls back the chunk when a row would not rebuild', function () {
    legacyHealthLog($this->system, $this->payloads['mysql agent']);
    legacyHealthLog($this->system, $this->payloads['mssql agent']);
    $before = rawMetaData();

    app()->instance(AgentSnapshotService::class, new class(app(HealthLogPayloadSplitter::class)) extends AgentSnapshotService
    {
        public function restore(array $metrics, ?MonitoredSystemAgentSnapshot $snapshot): array
        {
            return $metrics;
        }
    });

    $this->artisan('health-logs:slim')
        ->expectsOutputToContain('would not rebuild to its original payload. Its chunk was rolled back. Resume with --from-id=0.')
        ->assertFailed();

    expect(rawMetaData())->toBe($before)
        ->and(HealthLog::whereNotNull('agent_snapshot_id')->exists())->toBeFalse()
        ->and(MonitoredSystemAgentSnapshot::count())->toBe(0);
});

it('rejects an out-of-range chunk size', function () {
    $this->artisan('health-logs:slim --chunk=0')->assertFailed();
});
