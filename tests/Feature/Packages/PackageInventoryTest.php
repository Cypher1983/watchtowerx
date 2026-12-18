<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemNpmPackage;
use App\Models\MonitoredSystemPackage;
use App\Models\User;
use App\Services\Packages\PackageInventoryService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    $this->firstList = Carbon::parse('2026-11-01 08:00:00');
    $this->system = MonitoredSystem::factory()->create([
        'packages_reported_at' => '2026-12-18 09:00:00',
        'npm_packages_reported_at' => null,
    ]);
    $this->package = fn (string $name, string $version, string $firstSeen, ?string $removed = null) => MonitoredSystemPackage::create([
        'monitored_system_id' => $this->system->id,
        'name' => $name,
        'version' => $version,
        'first_seen_at' => $firstSeen,
        'last_seen_at' => $removed ?? '2026-12-18 09:00:00',
        'removed_at' => $removed,
    ]);
    $this->inventory = fn (): array => app(PackageInventoryService::class)->forSystem($this->system->fresh(), now());
});

it('lists the installed versions by name, without removed ones', function () {
    ($this->package)('symfony/console', 'v7.2.0', '2026-11-01 08:00:00');
    ($this->package)('laravel/framework', 'v13.1.0', '2026-12-10 08:00:00');
    ($this->package)('laravel/framework', 'v13.0.0', '2026-11-01 08:00:00', '2026-12-10 08:00:00');

    $composer = ($this->inventory)()['composer'];

    expect($composer['installed_total'])->toBe(2)
        ->and(array_column($composer['installed'], 'name'))->toBe(['laravel/framework', 'symfony/console'])
        ->and($composer['installed'][0]['version'])->toBe('v13.1.0')
        ->and(($this->inventory)()['npm'])->toBeNull();
});

it('pairs a version replaced in the same report into an upgrade or a downgrade', function () {
    ($this->package)('laravel/framework', 'v13.0.0', '2026-11-01 08:00:00', '2026-12-10 08:00:00');
    ($this->package)('laravel/framework', 'v13.1.0', '2026-12-10 08:00:00');
    ($this->package)('guzzlehttp/guzzle', '7.9.0', '2026-11-01 08:00:00', '2026-12-12 08:00:00');
    ($this->package)('guzzlehttp/guzzle', '7.8.0', '2026-12-12 08:00:00');

    $changes = ($this->inventory)()['composer']['changes'];

    expect($changes)->toBe([
        ['kind' => 'downgraded', 'name' => 'guzzlehttp/guzzle', 'from' => '7.9.0', 'to' => '7.8.0', 'at' => Carbon::parse('2026-12-12 08:00:00')->toIso8601String()],
        ['kind' => 'upgraded', 'name' => 'laravel/framework', 'from' => 'v13.0.0', 'to' => 'v13.1.0', 'at' => Carbon::parse('2026-12-10 08:00:00')->toIso8601String()],
    ]);
});

it('lists added and removed packages, newest first', function () {
    ($this->package)('symfony/console', 'v7.2.0', '2026-11-01 08:00:00');
    ($this->package)('spatie/laravel-backup', '9.0.0', '2026-12-15 08:00:00');
    ($this->package)('old/package', '1.0.0', '2026-11-01 08:00:00', '2026-12-16 08:00:00');

    $changes = ($this->inventory)()['composer']['changes'];

    expect(array_map(fn ($c) => [$c['kind'], $c['name'], $c['from'], $c['to']], $changes))->toBe([
        ['removed', 'old/package', '1.0.0', null],
        ['added', 'spatie/laravel-backup', null, '9.0.0'],
    ]);
});

it('does not count the first list a system reported as changes', function () {
    Carbon::setTestNow('2026-11-05 10:00:00');
    ($this->package)('symfony/console', 'v7.2.0', '2026-11-01 08:00:00');
    ($this->package)('laravel/framework', 'v13.0.0', '2026-11-01 08:00:00');

    expect(($this->inventory)()['composer']['changes'])->toBe([]);
});

it('leaves out changes older than the window', function () {
    ($this->package)('symfony/console', 'v7.2.0', '2026-10-01 08:00:00');
    ($this->package)('spatie/laravel-backup', '9.0.0', '2026-11-10 08:00:00');

    expect(($this->inventory)()['composer']['changes'])->toBe([]);
});

it('marks a change between versions semver cannot compare', function () {
    ($this->package)('acme/tool', 'dev-main', '2026-11-01 08:00:00', '2026-12-10 08:00:00');
    ($this->package)('acme/tool', 'dev-feature/x', '2026-12-10 08:00:00');

    expect(($this->inventory)()['composer']['changes'][0]['kind'])->toBe('changed');
});

it('includes npm packages once the agent reports them', function () {
    $this->system->update(['npm_packages_reported_at' => '2026-12-18 09:00:00']);
    MonitoredSystemNpmPackage::create([
        'monitored_system_id' => $this->system->id,
        'name' => 'vue',
        'version' => '3.5.0',
        'first_seen_at' => '2026-12-01 08:00:00',
        'last_seen_at' => '2026-12-18 09:00:00',
    ]);

    $npm = ($this->inventory)()['npm'];

    expect($npm['installed_total'])->toBe(1)
        ->and($npm['installed'][0]['name'])->toBe('vue')
        ->and($npm['changes'])->toBe([]);
});

it('gives the site page the inventory as a deferred prop', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = tap(User::factory()->create())->assignRole('admin');
    ($this->package)('symfony/console', 'v7.2.0', '2026-11-01 08:00:00');

    $this->actingAs($user)
        ->get(route('monitored-sites.show', $this->system))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->missing('packageInventory')
            ->loadDeferredProps('packages', fn ($reload) => $reload
                ->where('packageInventory.composer.installed_total', 1)
                ->where('packageInventory.change_days', PackageInventoryService::CHANGE_DAYS)));
});
