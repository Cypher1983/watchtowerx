<?php

declare(strict_types=1);

use App\Enums\Permission as P;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('creates every permission defined in the enum', function () {
    expect(Permission::pluck('name')->sort()->values()->all())
        ->toBe(collect(P::values())->sort()->values()->all());
});

it('grants admin every permission', function () {
    expect(Role::findByName('admin')->permissions)->toHaveCount(count(P::cases()));
});

it('keeps force delete admin-only', function (string $role) {
    expect(Role::findByName($role)->hasPermissionTo(P::ForceDeleteMonitoredSystems->value))->toBeFalse();
})->with(['manager', 'viewer']);

it('never gives viewers write access', function () {
    $writes = Role::findByName('viewer')->permissions->pluck('name')
        ->filter(fn (string $name) => preg_match('/^(create|update|delete|toggle|execute|manage|restore|force|regenerate) /', $name)
            && $name !== P::UpdateProfile->value);

    expect($writes->values()->all())->toBe([]);
});

it('is idempotent', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Permission::count())->toBe(count(P::cases()))
        ->and(Role::count())->toBe(3);
});
