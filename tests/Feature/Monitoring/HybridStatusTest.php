<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    // Probed over HTTP and running a BeaconX agent.
    $this->system = MonitoredSystem::factory()->create([
        'url' => 'https://hybrid.example.test',
        'is_active' => true,
        'enable_cron_monitoring' => true,
        'http_checks_enabled' => true,
        'enable_beaconx_monitoring' => true,
        'http_online' => true,
        'beacon_online' => true,
        'is_online' => true,
        'status' => 'Up',
        'consecutive_failures' => 0,
        'last_beacon_at' => now(),
    ]);
});

/** Run one HTTP check per status code, in order. */
function probe(MonitoredSystem $system, int ...$statuses): void
{
    $sequence = Http::sequence();
    foreach ($statuses as $status) {
        $sequence->push('', $status);
    }
    Http::fake(['hybrid.example.test*' => $sequence]);

    foreach ($statuses as $_) {
        app(UrlMonitorService::class)->monitorSite($system->fresh());
    }
}

it('keeps the system down when HTTP succeeds but the beacon is confirmed silent', function () {
    $this->system->update(['beacon_online' => false, 'is_online' => false, 'status' => 'Down']);

    probe($this->system, 200);

    $fresh = $this->system->fresh();
    expect($fresh->http_online)->toBeTrue()
        ->and($fresh->is_online)->toBeFalse()
        ->and($fresh->status)->toBe('Down')
        ->and($fresh->down_sources)->toBe(['beacon']);
});

it('marks the system down after two HTTP failures while the beacon is healthy', function () {
    probe($this->system, 404, 404);

    $fresh = $this->system->fresh();
    expect($fresh->http_online)->toBeFalse()
        ->and($fresh->beacon_online)->toBeTrue()
        ->and($fresh->status)->toBe('Down')
        ->and($fresh->down_sources)->toBe(['http']);
    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});

it('sends the HTTP up alert when HTTP recovers', function () {
    probe($this->system, 404, 404, 200);

    expect($this->system->fresh()->is_online)->toBeTrue();
    Queue::assertPushed(SendSiteUpAlertJob::class, 1);
});

it('does not mark the system down on a single HTTP failure', function () {
    probe($this->system, 404);

    expect($this->system->fresh()->is_online)->toBeTrue()
        ->and($this->system->fresh()->consecutive_failures)->toBe(1);
});
