<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ProductRelease;
use App\Services\Security\Sources\BeaconXVersionSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true]);
    ProductRelease::factory()->create(['product' => 'beaconx', 'cycle' => '8', 'latest' => '8.4.0', 'support_ends_on' => null, 'eol_on' => null, 'eol_reached' => true]);
    ProductRelease::factory()->create(['product' => 'beaconx', 'cycle' => '9', 'latest' => '9.2.0', 'support_ends_on' => null, 'eol_on' => null]);
});

function reportAgent(MonitoredSystem $site, string $version): void
{
    $site->agentSnapshots()->create([
        'hash' => hash('sha256', $version), 'facts' => ['runtime' => ['php' => '8.4.1'], 'beaconx_version' => $version],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

it('finds an agent behind the newest release', function (string $version, ?string $severity) {
    reportAgent($this->site, $version);

    $findings = [...app(BeaconXVersionSource::class)->collect()];

    if ($severity === null) {
        expect($findings)->toBe([]);

        return;
    }

    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity)->toBe($severity)
        ->and($findings[0]->title)->toBe("BeaconX {$version} is behind 9.2.0")
        ->and($findings[0]->recommendation)->toContain('composer update watchtowerx/beaconx');
})->with([
    'an older 9.x' => ['v9.1.0', 'low'],
    'an unsupported 8.x' => ['v8.4.0', 'medium'],
    'the newest' => ['v9.2.0', null],
    'an unknown line' => ['v7.0.0', null],
]);
