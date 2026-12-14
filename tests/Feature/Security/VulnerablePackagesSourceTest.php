<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use App\Models\SecurityFinding;
use App\Services\Security\Sources\VulnerablePackagesSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['name' => 'Portal', 'is_active' => true]);
});

function installPackage(MonitoredSystem $site, string $name, string $version, array $extra = []): MonitoredSystemPackage
{
    return MonitoredSystemPackage::factory()->create(['monitored_system_id' => $site->id, 'name' => $name, 'version' => $version, ...$extra]);
}

it('finds each installed package an advisory affects, as severe as its worst advisory', function () {
    installPackage($this->site, 'laravel/framework', 'v10.2.0');
    installPackage($this->site, 'guzzlehttp/psr7', 'v2.6.0');
    PackageAdvisory::factory()->create(['package_name' => 'laravel/framework', 'affected_versions' => '<10.48.29', 'severity' => 'medium', 'cve' => 'CVE-2025-27515']);
    PackageAdvisory::factory()->create(['package_name' => 'laravel/framework', 'affected_versions' => '>=10.0,<10.10', 'severity' => 'critical', 'cve' => null, 'advisory_id' => 'PKSA-crit']);
    PackageAdvisory::factory()->create(['package_name' => 'guzzlehttp/psr7', 'affected_versions' => '<2.4.5', 'severity' => 'high']);

    $findings = [...app(VulnerablePackagesSource::class)->collect()];

    expect($findings)->toHaveCount(1);
    expect($findings[0]->subject->is($this->site))->toBeTrue()
        ->and($findings[0]->fingerprint)->toBe('composer:laravel/framework')
        ->and($findings[0]->severity)->toBe('critical')
        ->and($findings[0]->title)->toBe('laravel/framework v10.2.0 has 2 known vulnerabilities')
        ->and($findings[0]->recommendation)->toContain('composer update laravel/framework')
        ->and($findings[0]->recommendation)->toContain('PKSA-crit, CVE-2025-27515')
        ->and($findings[0]->details['advisories'])->toHaveCount(2);
});

it('counts an advisory without a severity as medium', function () {
    installPackage($this->site, 'vendor/package', 'v0.9.0');
    PackageAdvisory::factory()->create(['severity' => null]);

    $findings = [...app(VulnerablePackagesSource::class)->collect()];

    expect($findings[0]->severity)->toBe('medium')
        ->and($findings[0]->title)->toBe('vendor/package v0.9.0 has 1 known vulnerability');
});

it('leaves out removed packages and inactive sites', function () {
    $inactive = MonitoredSystem::factory()->create(['is_active' => false]);
    installPackage($inactive, 'vendor/package', 'v0.9.0');
    installPackage($this->site, 'vendor/package', 'v0.9.0', ['removed_at' => now()]);
    PackageAdvisory::factory()->create();

    expect([...app(VulnerablePackagesSource::class)->collect()])->toBe([]);
});

it('records the findings and resolves them once the package is updated', function () {
    $package = installPackage($this->site, 'vendor/package', 'v0.9.0');
    PackageAdvisory::factory()->create(['severity' => 'high']);

    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'composer_advisory')->sole()->severity)->toBe('high');

    $package->update(['removed_at' => now()]);
    installPackage($this->site, 'vendor/package', 'v1.0.0');

    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'composer_advisory')->count())->toBe(0);
});
