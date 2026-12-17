<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\NpmPackageSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * @param  list<array{0: string, 1: string}>  $packages  [name, version] pairs
 */
function npmReport(array $packages, ?string $hash = null): array
{
    return [
        'content_hash' => $hash ?? str_repeat('ab', 32),
        'packages' => array_map(fn (array $package) => ['name' => $package[0], 'version' => $package[1]], $packages),
    ];
}

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->sync = app(NpmPackageSyncService::class);
    $this->first = Carbon::parse('2026-12-17 08:00:00');
    $this->later = Carbon::parse('2026-12-17 09:00:00');
});

it('records each installed name and version, and the lock hash', function () {
    $this->sync->sync($this->system, npmReport([['axios', '1.7.9'], ['semver', '6.3.1'], ['semver', '7.6.3'], ['@vue/shared', '3.5.13']]), $this->first);

    expect($this->system->npmPackages()->installed()->orderBy('name')->orderBy('version')->get()->map(fn ($p) => "{$p->name}@{$p->version}")->all())
        ->toBe(['@vue/shared@3.5.13', 'axios@1.7.9', 'semver@6.3.1', 'semver@7.6.3'])
        ->and($this->system->fresh()->npm_content_hash)->toBe(str_repeat('ab', 32))
        ->and($this->system->fresh()->npm_packages_reported_at->equalTo($this->first))->toBeTrue();
});

it('keeps unchanged versions, and removes what is gone without deleting it', function () {
    $this->sync->sync($this->system, npmReport([['axios', '1.7.9'], ['semver', '6.3.1']]), $this->first);
    $this->sync->sync($this->system, npmReport([['axios', '1.7.9'], ['semver', '7.6.3']]), $this->later);

    $packages = $this->system->npmPackages()->orderBy('id')->get();

    expect($packages)->toHaveCount(3)
        ->and($packages[0]->last_seen_at->equalTo($this->later))->toBeTrue()
        ->and($packages[1]->removed_at->equalTo($this->later))->toBeTrue()
        ->and($packages[2]->version)->toBe('7.6.3')
        ->and($this->system->historyCounts())->toHaveKey('npm package records', 3);
});

it('changes nothing for a report with only the hash, or a malformed one', function (mixed $npm) {
    $this->sync->sync($this->system, npmReport([['axios', '1.7.9']]), $this->first);
    $this->sync->sync($this->system, $npm, $this->later);

    expect($this->system->npmPackages()->installed()->count())->toBe(1)
        ->and($this->system->fresh()->npm_packages_reported_at->equalTo($this->first))->toBeTrue();
})->with([
    'hash only' => [['content_hash' => str_repeat('ab', 32), 'packages' => null]],
    'missing' => [null],
    'not an array' => ['npm'],
    'packages not a list' => [['packages' => ['axios' => '1.7.9']]],
]);

it('skips entries that are not npm packages', function () {
    $this->sync->sync($this->system, ['content_hash' => 'not-a-hash', 'packages' => [
        ['name' => 'axios', 'version' => '1.7.9'],
        ['name' => '../etc', 'version' => '1.0.0'],
        ['name' => 'from-git', 'version' => 'git+ssh://github.com/acme/x.git'],
        ['name' => 'array', 'version' => ['1.0.0']],
        'not an entry',
    ]], $this->first);

    expect($this->system->npmPackages()->pluck('name')->all())->toBe(['axios'])
        ->and($this->system->fresh()->npm_content_hash)->toBeNull();
});
