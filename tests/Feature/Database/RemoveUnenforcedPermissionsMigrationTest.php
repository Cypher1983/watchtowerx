<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function removeUnenforcedPermissionsMigration(): object
{
    return require database_path('migrations/2026_11_19_000001_remove_unenforced_permissions.php');
}

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('removes the unenforced permissions and leaves every enforced one', function () {
    removeUnenforcedPermissionsMigration()->down(); // recreate the prod state first
    $before = Permission::count();

    removeUnenforcedPermissionsMigration()->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Permission::count())->toBe($before - 21)
        ->and(Permission::where('name', 'export reports')->exists())->toBeFalse()
        ->and(Permission::where('name', 'view monitored systems')->exists())->toBeTrue()
        ->and(Role::findByName('manager')->hasPermissionTo('execute scheduled tasks'))->toBeTrue();
});

it('restores the permissions and their prod role grants on rollback', function () {
    removeUnenforcedPermissionsMigration()->down();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(Role::findByName('viewer')->hasPermissionTo('export alerts'))->toBeTrue()
        ->and(Role::findByName('manager')->hasPermissionTo('delete profile'))->toBeTrue()
        ->and(Role::findByName('viewer')->hasPermissionTo('delete profile'))->toBeFalse()
        ->and(Role::findByName('admin')->hasPermissionTo('manage backups'))->toBeTrue();
});
