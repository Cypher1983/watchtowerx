<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\Security\Sources\DebugModeSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true, 'env_type' => 'Staging']);
});

function reportSecurity(MonitoredSystem $site, array $facts): void
{
    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => ['runtime' => ['php' => '8.4.1'], ...$facts],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

it('finds debug mode on in production', function (array $facts, string $envType, bool $found) {
    $this->site->update(['env_type' => $envType]);
    reportSecurity($this->site, $facts);

    $findings = [...app(DebugModeSource::class)->collect()];

    expect($findings)->toHaveCount($found ? 1 : 0);

    if ($found) {
        expect($findings[0]->severity)->toBe('critical')
            ->and($findings[0]->title)->toBe('Debug mode is on in production')
            ->and($findings[0]->recommendation)->toContain('APP_DEBUG=false');
    }
})->with([
    'APP_ENV production' => [['environment' => 'production', 'security' => ['debug_mode' => true]], 'Staging', true],
    'APP_ENV Production, any case' => [['environment' => 'Production', 'security' => ['debug_mode' => true]], 'Staging', true],
    'APP_ENV local beats the filing' => [['environment' => 'local', 'security' => ['debug_mode' => true]], 'Production', false],
    'no APP_ENV, filed under production' => [['security' => ['debug_mode' => true]], 'Production', true],
    'no APP_ENV, filed under staging' => [['security' => ['debug_mode' => true]], 'Staging', false],
    'debug off' => [['environment' => 'production', 'security' => ['debug_mode' => false]], 'Production', false],
    'not reported' => [['environment' => 'production'], 'Production', false],
    'odd value' => [['environment' => 'production', 'security' => ['debug_mode' => 'true']], 'Production', false],
]);

it('skips sites not monitored by BeaconX', function () {
    $this->site->update(['enable_beaconx_monitoring' => false]);
    reportSecurity($this->site, ['environment' => 'production', 'security' => ['debug_mode' => true]]);

    expect([...app(DebugModeSource::class)->collect()])->toBe([]);
});
