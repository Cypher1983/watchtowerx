<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('derives overall status from both signals', function (?bool $http, ?bool $beacon, bool $online, array $sources) {
    $system = MonitoredSystem::factory()->make(['http_online' => $http, 'beacon_online' => $beacon]);

    $system->recomputeOverallStatus();

    expect($system->is_online)->toBe($online)
        ->and($system->status)->toBe($online ? 'Up' : 'Down')
        ->and($system->down_sources)->toBe($sources);
})->with([
    'both up' => [true, true, true, []],
    'http only, up' => [true, null, true, []],
    'beacon pending' => [null, null, true, []],
    'http down' => [false, true, false, ['http']],
    'beacon down' => [true, false, false, ['beacon']],
    'beacon down, no http' => [null, false, false, ['beacon']],
    'both down' => [false, false, false, ['http', 'beacon']],
]);

it('stamps last_downtime_at only on the up to down transition', function () {
    $system = MonitoredSystem::factory()->make(['is_online' => true, 'http_online' => true, 'last_downtime_at' => null]);

    $system->http_online = false;
    $system->recomputeOverallStatus();
    $firstDown = $system->last_downtime_at;

    $this->travel(5)->minutes();
    $system->beacon_online = false;
    $system->recomputeOverallStatus();

    expect($firstDown)->not->toBeNull()
        ->and($system->last_downtime_at->equalTo($firstDown))->toBeTrue();
});

it('summarises the overall status for alert messages', function (?bool $http, ?bool $beacon, string $summary) {
    $system = MonitoredSystem::factory()->make(['http_online' => $http, 'beacon_online' => $beacon]);

    expect($system->overallStatusSummary())->toBe($summary);
})->with([
    [true, true, 'Up'],
    [false, true, 'Down (HTTP check failing)'],
    [true, false, 'Down (beacon silent)'],
    [false, false, 'Down (HTTP check failing and beacon silent)'],
]);
