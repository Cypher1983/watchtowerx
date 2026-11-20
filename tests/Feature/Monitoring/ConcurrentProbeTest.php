<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => Queue::fake());

function probedSite(string $url): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'url' => $url, 'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
        'http_online' => true, 'is_online' => true, 'status' => 'Up', 'consecutive_failures' => 0,
    ]);
}

it('handles each site of a concurrent run like a single check, retries included', function () {
    $healthy = probedSite('https://93.184.216.34');
    $flaky = probedSite('https://93.184.216.35');
    $missing = probedSite('https://93.184.216.36');

    Http::fake([
        '93.184.216.34*' => Http::response('', 200),
        '93.184.216.35*' => Http::sequence()->pushFailedConnection()->push('', 200),
        '93.184.216.36*' => Http::response('', 404),
    ]);

    $results = collect(app(UrlMonitorService::class)->monitorAllSites())->keyBy('url');

    expect($results[$healthy->url]['status'])->toBe('Up')
        ->and($results[$flaky->url]['status'])->toBe('Up') // first attempt failed, retry succeeded
        ->and($missing->fresh()->consecutive_failures)->toBe(1); // 404 is not retried; one strike
});

it('never fetches a site whose URL no longer resolves to a public address', function () {
    $public = probedSite('https://93.184.216.34');
    $internal = probedSite('http://10.0.0.5');
    Http::fake(['93.184.216.34*' => Http::response('', 200)]);

    app(UrlMonitorService::class)->monitorAllSites();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '10.0.0.5'));
    expect($internal->fresh()->last_error)->toBe('Blocked: URL does not resolve to a public address')
        ->and($public->fresh()->http_online)->toBeTrue();
});
