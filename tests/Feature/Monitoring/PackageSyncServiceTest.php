<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use App\Services\MonitoredSystemServices\PackageSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

const PACKAGE_LOCK_HASH = '0123456789abcdef0123456789abcdef';

/**
 * @param  array<string, string>  $versions  version by package name
 */
function composerReport(array $versions, ?string $hash = PACKAGE_LOCK_HASH): array
{
    return [
        'content_hash' => $hash,
        'packages' => collect($versions)->map(fn (string $version, string $name) => compact('name', 'version'))->values()->all(),
    ];
}

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->sync = app(PackageSyncService::class);
    $this->first = Carbon::parse('2026-12-11 08:00:00');
    $this->later = Carbon::parse('2026-12-11 09:00:00');
});

it('records the reported packages and the lock hash', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0', 'guzzlehttp/guzzle' => '7.9.2']), $this->first);

    expect($this->system->packages()->installed()->pluck('version', 'name')->all())
        ->toEqual(['laravel/framework' => 'v13.1.0', 'guzzlehttp/guzzle' => '7.9.2'])
        ->and($this->system->fresh()->composer_content_hash)->toBe(PACKAGE_LOCK_HASH)
        ->and($this->system->fresh()->packages_reported_at->equalTo($this->first))->toBeTrue();
});

it('keeps an unchanged package in its row and moves last_seen_at', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->first);
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->later);

    $package = MonitoredSystemPackage::sole();

    expect($package->first_seen_at->equalTo($this->first))->toBeTrue()
        ->and($package->last_seen_at->equalTo($this->later))->toBeTrue()
        ->and($package->removed_at)->toBeNull();
});

it('keeps the old version as history when a package is upgraded', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->first);
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.2.0']), $this->later);

    $old = MonitoredSystemPackage::where('version', 'v13.1.0')->sole();

    expect($old->removed_at->equalTo($this->later))->toBeTrue()
        ->and($this->system->packages()->installed()->pluck('version')->all())->toBe(['v13.2.0'])
        ->and(MonitoredSystemPackage::count())->toBe(2);
});

it('marks a package that is no longer installed as removed', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0', 'old/package' => '1.0.0']), $this->first);
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->later);

    expect(MonitoredSystemPackage::where('name', 'old/package')->sole()->removed_at->equalTo($this->later))->toBeTrue();
});

it('records a package again when it is reinstalled', function () {
    $this->sync->sync($this->system, composerReport(['some/package' => '1.0.0']), $this->first);
    $this->sync->sync($this->system, composerReport([]), $this->later);
    $this->sync->sync($this->system, composerReport(['some/package' => '1.0.0']), $this->later->copy()->addHour());

    expect(MonitoredSystemPackage::count())->toBe(2)
        ->and($this->system->packages()->installed()->count())->toBe(1);
});

it('changes nothing when a report carries only the lock hash', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->first);
    $this->sync->sync($this->system, ['content_hash' => PACKAGE_LOCK_HASH, 'packages' => null], $this->later);

    expect(MonitoredSystemPackage::sole()->last_seen_at->equalTo($this->first))->toBeTrue()
        ->and($this->system->fresh()->packages_reported_at->equalTo($this->first))->toBeTrue();
});

it('ignores a missing or malformed composer section', function (mixed $composer) {
    $this->sync->sync($this->system, $composer, $this->first);

    expect(MonitoredSystemPackage::count())->toBe(0)
        ->and($this->system->fresh()->packages_reported_at)->toBeNull();
})->with([
    'missing' => [null],
    'not an array' => ['composer'],
    'packages not a list' => [['packages' => ['laravel/framework' => 'v13.1.0']]],
]);

it('skips entries that are not valid packages', function () {
    $this->sync->sync($this->system, ['content_hash' => 'not-a-hash', 'packages' => [
        ['name' => 'laravel/framework', 'version' => 'v13.1.0'],
        ['name' => 'Not A Package', 'version' => '1.0.0'],
        ['name' => 'no-vendor', 'version' => '1.0.0'],
        ['name' => 'some/package', 'version' => ''],
        ['name' => 'other/package', 'version' => str_repeat('1', 101)],
        ['name' => 'array/version', 'version' => ['1.0.0']],
        'not an entry',
    ]], $this->first);

    expect($this->system->packages()->pluck('name')->all())->toBe(['laravel/framework'])
        ->and($this->system->fresh()->composer_content_hash)->toBeNull();
});

it('keeps package records out of reach of a permanent delete', function () {
    $this->sync->sync($this->system, composerReport(['laravel/framework' => 'v13.1.0']), $this->first);

    expect($this->system->historyCounts())->toBe(['package records' => 1]);
});
