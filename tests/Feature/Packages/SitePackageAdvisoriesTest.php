<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use App\Models\User;
use App\Services\MonitoredSystemServices\SiteDashboardService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');

    PackageAdvisory::factory()->create([
        'advisory_id' => 'PKSA-guzzle', 'package_name' => 'guzzlehttp/guzzle',
        'affected_versions' => '<7.17.4', 'severity' => 'low', 'title' => 'Header bug',
    ]);
    PackageAdvisory::factory()->create([
        'advisory_id' => 'PKSA-laravel', 'package_name' => 'laravel/framework',
        'affected_versions' => '<13.1.5', 'severity' => 'high', 'title' => 'Mass assignment bypass',
    ]);

    $this->reporting = fn (array $attributes, array $packages) => tap(
        MonitoredSystem::factory()->create($attributes + ['is_active' => true, 'packages_reported_at' => now()]),
        function (MonitoredSystem $system) use ($packages) {
            foreach ($packages as $name => $version) {
                MonitoredSystemPackage::factory()->for($system)->create(compact('name', 'version'));
            }
        },
    );
});

function sitePackageAdvisories(MonitoredSystem $site): ?array
{
    $props = app(SiteDashboardService::class)->props($site->id, now()->subDays(7), now(), now());

    return app()->call($props['packageAdvisories']);
}

it('shows a site its vulnerable packages, worst first', function () {
    $site = ($this->reporting)([], ['guzzlehttp/guzzle' => '7.9.2', 'laravel/framework' => 'v13.1.0', 'safe/package' => '1.0.0']);

    $advisories = sitePackageAdvisories($site);

    expect($advisories['installed'])->toBe(3)
        ->and(array_column($advisories['vulnerable'], 'name'))->toBe(['laravel/framework', 'guzzlehttp/guzzle'])
        ->and($advisories['vulnerable'][0]['advisories'][0]['title'])->toBe('Mass assignment bypass');
});

it('shows no advisories panel for a site that has never reported packages', function () {
    expect(sitePackageAdvisories(MonitoredSystem::factory()->create()))->toBeNull();
});
