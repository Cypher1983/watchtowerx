<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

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

it('shows on the server page the vulnerable packages of its active sites, worst first', function () {
    $server = Server::factory()->create();
    ($this->reporting)(['server_id' => $server->id, 'name' => 'Blog'], ['guzzlehttp/guzzle' => '7.9.2']);
    ($this->reporting)(['server_id' => $server->id, 'name' => 'Shop'], ['laravel/framework' => 'v13.1.0']);
    ($this->reporting)(['server_id' => $server->id, 'name' => 'Old', 'is_active' => false], ['laravel/framework' => 'v13.0.0']);
    ($this->reporting)(['name' => 'Elsewhere'], ['laravel/framework' => 'v13.0.0']);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page
            ->where('packageAdvisories.reporting_sites', 2)
            ->has('packageAdvisories.vulnerable', 2)
            ->where('packageAdvisories.vulnerable.0.name', 'laravel/framework')
            ->where('packageAdvisories.vulnerable.0.system.name', 'Shop')
            ->where('packageAdvisories.vulnerable.0.severity', 'high')
            ->where('packageAdvisories.vulnerable.1.system.name', 'Blog'));
});

it('tells the server page when none of its sites report packages', function () {
    $server = Server::factory()->create();
    MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true]);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page
            ->where('packageAdvisories', ['reporting_sites' => 0, 'vulnerable' => []]));
});
