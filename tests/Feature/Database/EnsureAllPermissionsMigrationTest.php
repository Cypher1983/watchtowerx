<?php

declare(strict_types=1);

use App\Enums\Permission as P;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

function runEnsureAllPermissionsMigration(): void
{
    (require database_path('migrations/2026_11_18_000006_ensure_all_permissions_exist.php'))->up();
}

beforeEach(function () {
    // Recreate the deployed state: only the legacy permissions exist.
    Permission::query()->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $legacy = ['delete monitored systems', 'update monitored systems', 'view system settings', 'update system settings', 'view dashboard'];
    foreach ($legacy as $name) {
        Permission::create(['name' => $name, 'guard_name' => 'web']);
    }

    Role::create(['name' => 'admin', 'guard_name' => 'web'])->givePermissionTo($legacy);
    Role::create(['name' => 'manager', 'guard_name' => 'web'])
        ->givePermissionTo(['delete monitored systems', 'update monitored systems', 'view system settings']);
    Role::create(['name' => 'viewer', 'guard_name' => 'web'])->givePermissionTo(['view system settings', 'view dashboard']);
});

it('creates every enum permission and grants them all to admin', function () {
    runEnsureAllPermissionsMigration();

    expect(Permission::count())->toBe(count(P::cases()))
        ->and(Role::findByName('admin')->permissions)->toHaveCount(count(P::cases()));
});

it('passes new granular permissions to roles that had the coarser one', function () {
    runEnsureAllPermissionsMigration();

    $manager = Role::findByName('manager');
    $viewer = Role::findByName('viewer');

    expect($manager->hasPermissionTo('restore monitored systems'))->toBeTrue()
        ->and($manager->hasPermissionTo('regenerate beacon tokens'))->toBeTrue()
        ->and($manager->hasPermissionTo('view alert contacts'))->toBeTrue()
        ->and($manager->hasPermissionTo('manage alert contacts'))->toBeFalse()
        ->and($manager->hasPermissionTo('force delete monitored systems'))->toBeFalse()
        ->and($manager->hasPermissionTo('view email mailboxes'))->toBeFalse()
        ->and($viewer->hasPermissionTo('view alert contacts'))->toBeTrue()
        ->and($viewer->hasPermissionTo('restore monitored systems'))->toBeFalse();
});

it('never removes existing grants and is safe to run twice', function () {
    runEnsureAllPermissionsMigration();
    runEnsureAllPermissionsMigration();

    expect(Permission::count())->toBe(count(P::cases()))
        ->and(Role::findByName('viewer')->hasPermissionTo('view dashboard'))->toBeTrue();
});
