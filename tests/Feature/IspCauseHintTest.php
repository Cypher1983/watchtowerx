<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspCauseHint;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('signals', [
    'both quiet' => [false, false, IspCauseHint::CONNECTIVITY],
    'agent still reports' => [false, true, IspCauseHint::NOT_ISP],
    'site still answers' => [true, false, IspCauseHint::NOT_ISP],
    'all well' => [true, true, null],
    'no agent' => [false, null, null],
    'no HTTP checks' => [null, false, null],
]);

it('says whether the outage looks like the ISP', function (?bool $http, ?bool $beacon, ?string $kind) {
    $site = MonitoredSystem::factory()->make(['http_online' => $http, 'beacon_online' => $beacon]);

    expect(app(IspCauseHint::class)->kindFor($site))->toBe($kind)
        ->and(app(IspCauseHint::class)->for($site)['kind'] ?? null)->toBe($kind);
})->with('signals');

it('blames the ISP for several sites only when all point at the connection', function () {
    $quiet = MonitoredSystem::factory()->make(['http_online' => false, 'beacon_online' => false]);
    $reporting = MonitoredSystem::factory()->make(['http_online' => false, 'beacon_online' => true]);
    $unknown = MonitoredSystem::factory()->make(['http_online' => false, 'beacon_online' => null]);
    $hint = app(IspCauseHint::class);

    expect($hint->forSites([$quiet, $quiet])['kind'])->toBe(IspCauseHint::CONNECTIVITY)
        ->and($hint->forSites([$quiet, $reporting])['kind'])->toBe(IspCauseHint::NOT_ISP)
        ->and($hint->forSites([$quiet, $unknown]))->toBeNull()
        ->and($hint->forSites([]))->toBeNull();
});

it('shows the hint on the ISP email page', function () {
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co']);
    $site = MonitoredSystem::factory()->create([
        'isp_id' => $isp->id, 'is_active' => true, 'http_online' => false, 'beacon_online' => false,
    ]);

    $this->get(app(IspOutageEmailService::class)->linkFor($site))
        ->assertOk()
        ->assertSee('Likely the ISP');
});

it('gives the hint to the site header Notify ISP', function () {
    ConfigService::set('isp_email_sending', true);
    $site = MonitoredSystem::factory()->create([
        'isp_id' => Isp::factory()->create(['support_email' => 'support@fibre.co'])->id,
        'is_active' => true, 'http_online' => false, 'beacon_online' => true, 'is_online' => false,
    ]);

    expect(app(IspOutageEmailService::class)->forSiteHeader($site)['hint']['kind'])->toBe(IspCauseHint::NOT_ISP);
});
