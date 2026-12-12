<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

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

it('counts each listed system\'s vulnerable packages with the charts', function () {
    $shop = ($this->reporting)(['name' => 'Shop'], ['laravel/framework' => 'v13.1.0', 'guzzlehttp/guzzle' => '7.9.2']);
    $blog = ($this->reporting)(['name' => 'Blog'], ['laravel/framework' => 'v13.2.0']);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('vulnerablePackages')
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload
                ->where("vulnerablePackages.{$shop->id}", 2)
                ->missing("vulnerablePackages.{$blog->id}")));
});

it('leaves out systems the dashboard does not list', function () {
    $paused = ($this->reporting)(['name' => 'Old', 'is_active' => false], ['laravel/framework' => 'v13.0.0']);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload
                ->missing("vulnerablePackages.{$paused->id}")));
});
