<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use App\Services\Packages\VulnerablePackageService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->service = app(VulnerablePackageService::class);

    $this->install = fn (string $name, string $version, ?MonitoredSystem $system = null) => MonitoredSystemPackage::factory()
        ->for($system ?? $this->system)
        ->create(compact('name', 'version'));
});

it('lists the packages whose installed version an advisory affects', function () {
    ($this->install)('guzzlehttp/guzzle', '7.9.2');
    PackageAdvisory::factory()->create([
        'advisory_id' => 'PKSA-1', 'package_name' => 'guzzlehttp/guzzle',
        'affected_versions' => '<7.17.4|>=8.0.0,<8.6.4', 'severity' => 'low', 'title' => 'Header bug',
    ]);

    expect($this->service->forSystems([$this->system->id]))->toBe([
        $this->system->id => [[
            'name' => 'guzzlehttp/guzzle',
            'version' => '7.9.2',
            'severity' => 'low',
            'advisories' => [[
                'advisory_id' => 'PKSA-1',
                'title' => 'Header bug',
                'link' => PackageAdvisory::sole()->link,
                'cve' => null,
                'severity' => 'low',
            ]],
        ]],
    ]);
});

it('leaves out versions outside the affected ranges', function (string $version) {
    ($this->install)('guzzlehttp/guzzle', $version);
    PackageAdvisory::factory()->create(['package_name' => 'guzzlehttp/guzzle', 'affected_versions' => '<7.17.4|>=8.0.0,<8.6.4']);

    expect($this->service->forSystems([$this->system->id]))->toBe([]);
})->with(['patched 7.x' => '7.17.4', 'patched 8.x' => '8.6.4', 'branch' => 'dev-main']);

it('matches versions with a v prefix', function () {
    ($this->install)('laravel/framework', 'v13.1.0');
    PackageAdvisory::factory()->create(['package_name' => 'laravel/framework', 'affected_versions' => '>=13.0.0,<13.1.5']);

    expect($this->service->forSystems([$this->system->id]))->toHaveKey($this->system->id);
});

it('ignores removed versions and advisories with a range Composer cannot read', function () {
    MonitoredSystemPackage::factory()->for($this->system)->create(['name' => 'old/package', 'version' => '1.0.0', 'removed_at' => now()]);
    PackageAdvisory::factory()->create(['package_name' => 'old/package', 'affected_versions' => '<2.0.0']);
    ($this->install)('odd/package', '1.0.0');
    PackageAdvisory::factory()->create(['package_name' => 'odd/package', 'affected_versions' => 'not a range']);

    expect($this->service->forSystems([$this->system->id]))->toBe([]);
});

it('puts the worst packages and advisories first', function () {
    ($this->install)('a/low', '1.0.0');
    ($this->install)('b/critical', '1.0.0');
    PackageAdvisory::factory()->create(['advisory_id' => 'PKSA-low', 'package_name' => 'a/low', 'affected_versions' => '<2.0', 'severity' => 'low']);
    PackageAdvisory::factory()->create(['advisory_id' => 'PKSA-a', 'package_name' => 'b/critical', 'affected_versions' => '<2.0', 'severity' => null]);
    PackageAdvisory::factory()->create(['advisory_id' => 'PKSA-b', 'package_name' => 'b/critical', 'affected_versions' => '<2.0', 'severity' => 'critical']);

    $vulnerable = $this->service->forSystems([$this->system->id])[$this->system->id];

    expect(array_column($vulnerable, 'name'))->toBe(['b/critical', 'a/low'])
        ->and(array_column($vulnerable[0]['advisories'], 'advisory_id'))->toBe(['PKSA-b', 'PKSA-a'])
        ->and($vulnerable[0]['severity'])->toBe('critical');
});

it('keeps each system to its own packages', function () {
    $other = MonitoredSystem::factory()->create();
    ($this->install)('vendor/package', '1.0.0');
    ($this->install)('vendor/package', '3.0.0', $other);
    PackageAdvisory::factory()->create(['package_name' => 'vendor/package', 'affected_versions' => '<2.0']);

    expect(array_keys($this->service->forSystems([$this->system->id, $other->id])))->toBe([$this->system->id])
        ->and($this->service->forSystems([]))->toBe([]);
});
