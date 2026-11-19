<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use App\Services\MonitoredSystemServices\AgentSnapshotService;
use App\Services\MonitoredSystemServices\HealthLogPayloadSplitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->service = app(AgentSnapshotService::class);
    $this->system = MonitoredSystem::factory()->create();
    $this->payload = (require __DIR__.'/../../Fixtures/health_payloads.php')['mysql agent'];
});

it('stores the agent facts once and returns the slim metrics', function () {
    [$metrics, $snapshot] = $this->service->store($this->system, $this->payload, now());

    expect($metrics)->not->toHaveKey('runtime')
        ->and($snapshot->monitored_system_id)->toBe($this->system->id)
        ->and($snapshot->facts['runtime'])->toBe(['laravel' => '12.62.0', 'php' => '8.4.1'])
        ->and($snapshot->hash)->toBe(app(HealthLogPayloadSplitter::class)->hash($snapshot->facts));
});

it('reuses the snapshot while the facts are unchanged', function () {
    [, $first] = $this->service->store($this->system, $this->payload, now());
    [, $second] = $this->service->store($this->system, $this->payload, now()->addMinute());

    expect($second->id)->toBe($first->id)
        ->and(MonitoredSystemAgentSnapshot::count())->toBe(1);
});

it('starts a new snapshot when the agent facts change', function () {
    [, $before] = $this->service->store($this->system, $this->payload, now());

    $upgraded = $this->payload;
    $upgraded['runtime']['laravel'] = '13.0.0';
    [, $after] = $this->service->store($this->system, $upgraded, now()->addMinute());

    expect($after->id)->not->toBe($before->id)
        ->and($after->facts['runtime']['laravel'])->toBe('13.0.0');
});

it('keeps snapshots per system', function () {
    $other = MonitoredSystem::factory()->create();

    [, $mine] = $this->service->store($this->system, $this->payload, now());
    [, $theirs] = $this->service->store($other, $this->payload, now());

    expect($theirs->id)->not->toBe($mine->id)
        ->and($theirs->hash)->toBe($mine->hash);
});

it('refreshes last_seen_at at most hourly', function () {
    $start = Carbon::parse('2026-11-19 08:00:00');
    [, $snapshot] = $this->service->store($this->system, $this->payload, $start);

    $this->service->store($this->system, $this->payload, $start->copy()->addMinutes(59));
    expect($snapshot->fresh()->last_seen_at->equalTo($start))->toBeTrue();

    $this->service->store($this->system, $this->payload, $start->copy()->addMinutes(60));
    expect($snapshot->fresh()->last_seen_at->equalTo($start->copy()->addMinutes(60)))->toBeTrue();
});

it('moves first_seen_at back when older rows report the same facts', function () {
    $now = Carbon::parse('2026-11-19 08:00:00');
    [, $snapshot] = $this->service->store($this->system, $this->payload, $now);

    $this->service->store($this->system, $this->payload, $now->copy()->subDays(30));

    expect($snapshot->fresh()->first_seen_at->equalTo($now->copy()->subDays(30)))->toBeTrue()
        ->and($snapshot->fresh()->last_seen_at->equalTo($now))->toBeTrue();
});

it('records a snapshot even when the agent sent no static facts', function () {
    [$metrics, $snapshot] = $this->service->store($this->system, ['system' => ['cpu' => 1]], now());

    expect($snapshot->facts)->toBe([])
        ->and($metrics)->toBe(['system' => ['cpu' => 1]]);
});

it('restores the original payload from the metrics and the stored snapshot', function () {
    [$metrics, $snapshot] = $this->service->store($this->system, $this->payload, now());
    $splitter = app(HealthLogPayloadSplitter::class);

    $restored = $this->service->restore($metrics, MonitoredSystemAgentSnapshot::find($snapshot->id));

    expect($splitter->normalize($restored))->toBe($splitter->normalize($this->payload));
});

it('restores a legacy row without a snapshot as stored', function () {
    expect($this->service->restore($this->payload, null))->toBe($this->payload);
});
