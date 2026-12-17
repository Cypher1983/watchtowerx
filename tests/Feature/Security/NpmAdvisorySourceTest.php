<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\NpmAdvisory;
use App\Models\NpmAdvisoryMatch;
use App\Models\SecurityFinding;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\NpmAdvisorySource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'isp_id' => null]);
});

function npmSourceInstall(MonitoredSystem $site, string $name, string $version, bool $removed = false): void
{
    $site->npmPackages()->create([
        'name' => $name, 'version' => $version,
        'first_seen_at' => now(), 'last_seen_at' => now(), 'removed_at' => $removed ? now() : null,
    ]);
}

function npmSourceAdvisory(string $id, string $name, string $version, ?string $severity, array $extra = []): NpmAdvisory
{
    $advisory = NpmAdvisory::firstOrCreate(['advisory_id' => $id], [
        'title' => "Advisory {$id}", 'link' => "https://osv.dev/vulnerability/{$id}",
        'severity' => $severity, 'fetched_at' => now(), ...$extra,
    ]);
    NpmAdvisoryMatch::create([
        'npm_advisory_id' => $advisory->id, 'package_name' => $name, 'version' => $version,
        'first_matched_at' => now(), 'last_matched_at' => now(), 'unmatched_at' => $extra['unmatched_at'] ?? null,
    ]);

    return $advisory;
}

/**
 * @return array<string, FindingData>
 */
function npmSourceFindings(): array
{
    return collect([...app(NpmAdvisorySource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds each installed npm package an advisory affects, as severe as the worst', function () {
    npmSourceInstall($this->site, 'axios', '1.7.9');
    npmSourceInstall($this->site, 'vue', '3.5.13');
    npmSourceAdvisory('GHSA-aaaa-0000-0001', 'axios', '1.7.9', 'medium');
    npmSourceAdvisory('GHSA-aaaa-0000-0002', 'axios', '1.7.9', 'high', ['cve' => 'CVE-2025-27152']);

    $findings = npmSourceFindings();

    expect(array_keys($findings))->toBe(['npm:axios'])
        ->and($findings['npm:axios']->severity)->toBe('high')
        ->and($findings['npm:axios']->title)->toBe('npm axios 1.7.9 has 2 known vulnerabilities')
        ->and($findings['npm:axios']->recommendation)->toContain('CVE-2025-27152, GHSA-aaaa-0000-0001')
        ->and($findings['npm:axios']->details['advisories'][0]['advisory_id'])->toBe('GHSA-aaaa-0000-0002');
});

it('lists every affected version of a package in one finding', function () {
    npmSourceInstall($this->site, 'semver', '5.7.1');
    npmSourceInstall($this->site, 'semver', '6.3.0');
    npmSourceInstall($this->site, 'semver', '7.6.3');
    npmSourceAdvisory('GHSA-c2qf-rxjj-qqgw', 'semver', '5.7.1', null);
    npmSourceAdvisory('GHSA-c2qf-rxjj-qqgw', 'semver', '6.3.0', null);

    $finding = npmSourceFindings()['npm:semver'];

    expect($finding->title)->toBe('npm semver 5.7.1, 6.3.0 has 1 known vulnerability')
        ->and($finding->severity)->toBe('medium')
        ->and($finding->details['versions'])->toBe(['5.7.1', '6.3.0']);
});

it('ignores removed packages, unmatched and withdrawn advisories, and inactive sites', function () {
    npmSourceInstall($this->site, 'old', '1.0.0', removed: true);
    npmSourceAdvisory('GHSA-aaaa-0000-0003', 'old', '1.0.0', 'critical');
    npmSourceInstall($this->site, 'fixed', '1.0.0');
    npmSourceAdvisory('GHSA-aaaa-0000-0004', 'fixed', '1.0.0', 'critical', ['unmatched_at' => now()]);
    npmSourceInstall($this->site, 'withdrawn', '1.0.0');
    npmSourceAdvisory('GHSA-aaaa-0000-0005', 'withdrawn', '1.0.0', 'critical', ['withdrawn_at' => now()]);
    $inactive = MonitoredSystem::factory()->create(['is_active' => false, 'isp_id' => null]);
    npmSourceInstall($inactive, 'axios', '1.7.9');
    npmSourceAdvisory('GHSA-aaaa-0000-0006', 'axios', '1.7.9', 'critical');

    expect(npmSourceFindings())->toBe([]);
});

it('hashes a package name too long for the fingerprint', function () {
    $name = '@scope/'.str_repeat('a', 200);
    npmSourceInstall($this->site, $name, '1.0.0');
    npmSourceAdvisory('GHSA-aaaa-0000-0007', $name, '1.0.0', 'low');

    expect(array_keys(npmSourceFindings()))->toBe(['npm:sha1:'.sha1($name)]);
});

it('opens the findings when security is evaluated', function () {
    npmSourceInstall($this->site, 'axios', '1.7.9');
    npmSourceAdvisory('GHSA-aaaa-0000-0001', 'axios', '1.7.9', 'high');

    $this->artisan('security:evaluate')->assertSuccessful();

    $finding = SecurityFinding::open()->where('source', 'npm_advisory')->sole();

    expect($finding->fingerprint)->toBe('npm:axios')
        ->and($finding->subject_id)->toBe($this->site->id)
        ->and($finding->severity)->toBe('high');
});
