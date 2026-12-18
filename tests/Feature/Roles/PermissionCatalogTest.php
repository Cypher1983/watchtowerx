<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\PermissionCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// The grid's columns (PermissionGrid.vue): a name starting with one of these is "<action> <area>".
const GRID_ACTIONS = ['view', 'create', 'update', 'delete', 'export', 'toggle'];

function gridArea(string $permission): ?string
{
    [$first, $rest] = array_pad(explode(' ', $permission, 2), 2, null);

    return in_array($first, GRID_ACTIONS, true) && $rest !== null ? $rest : null;
}

it('describes every area of the grid, and only real ones', function () {
    $areas = collect(Permission::values())->map(fn (string $name) => gridArea($name))->filter()->unique()->sort()->values()->all();

    expect(collect(PermissionCatalog::AREAS)->keys()->sort()->values()->all())->toBe($areas);
});

it('describes every permission outside the grid, and names only real permissions', function () {
    $outside = collect(Permission::values())->filter(fn (string $name) => gridArea($name) === null)->values()->all();

    expect(array_diff($outside, array_keys(PermissionCatalog::PERMISSIONS)))->toBe([])
        ->and(array_diff(array_keys(PermissionCatalog::PERMISSIONS), Permission::values()))->toBe([]);
});

it('gives the role forms the help', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);

    $this->actingAs($admin)->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page->where('permissionHelp.areas.isps', PermissionCatalog::AREAS['isps']));
    $this->actingAs($admin)->get(route('roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page->has('permissionHelp.permissions.'.Permission::UpdateAlerts->value));
});
