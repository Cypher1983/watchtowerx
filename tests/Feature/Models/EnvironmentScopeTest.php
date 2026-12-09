<?php

declare(strict_types=1);

use App\Enums\Environment;
use App\Models\MonitoredSystem;
use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('reads ?env= values, defaulting to production', function (?string $query, ?Environment $expected) {
    expect(Environment::fromQuery($query))->toBe($expected);
})->with([
    'missing' => [null, Environment::Production],
    'all' => ['all', null],
    'lower case' => ['staging', Environment::Staging],
    'any case' => ['DEVELOPMENT', Environment::Development],
    'unknown' => ['qa', Environment::Production],
]);

it('reads env_type values, null when unset or unknown', function (?string $value, ?Environment $expected) {
    expect(Environment::fromValue($value))->toBe($expected);
})->with([
    'stored' => ['Staging', Environment::Staging],
    'lower case' => ['production', Environment::Production],
    'unset' => [null, null],
    'unknown' => ['QA', null],
]);

it('filters systems and servers by environment, or not at all for null', function () {
    $production = MonitoredSystem::factory()->create(['env_type' => 'Production']);
    $staging = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
    $productionServer = Server::factory()->create(['env_type' => 'Production']);
    $stagingServer = Server::factory()->create(['env_type' => 'Staging']);

    expect(MonitoredSystem::inEnvironment(Environment::Staging)->pluck('id')->all())->toBe([$staging->id])
        ->and(MonitoredSystem::inEnvironment(null)->count())->toBe(2)
        ->and($production->environment())->toBe(Environment::Production)
        ->and(Server::inEnvironment(Environment::Production)->pluck('id')->all())->toBe([$productionServer->id])
        ->and(Server::inEnvironment(null)->pluck('id')->sort()->values()->all())->toBe([$productionServer->id, $stagingServer->id]);
});
