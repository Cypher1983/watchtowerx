<?php

declare(strict_types=1);

use App\Enums\Permission as P;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission the code checks (the email mailbox permissions were
 * never created, so non-admins got PermissionDoesNotExist 500s) and grants the
 * new granular permissions to roles that already had the coarser permission
 * covering that action, so nobody loses access. Only adds; never removes.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    /** New permission => existing permission that previously authorised the same action. */
    private const INHERITED_GRANTS = [
        'restore monitored systems' => 'delete monitored systems',
        'regenerate beacon tokens' => 'update monitored systems',
        'view alert contacts' => 'view system settings',
        'manage alert contacts' => 'update system settings',
    ];

    private const INTRODUCED = [
        'restore monitored systems',
        'force delete monitored systems',
        'regenerate beacon tokens',
        'view alert contacts',
        'manage alert contacts',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (P::values() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        Role::where('name', 'admin')->where('guard_name', self::GUARD)->first()
            ?->givePermissionTo(P::values());

        foreach (self::INHERITED_GRANTS as $new => $existing) {
            Role::where('guard_name', self::GUARD)
                ->whereHas('permissions', fn ($query) => $query->where('name', $existing))
                ->get()
                ->each(fn (Role $role) => $role->givePermissionTo($new));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::INTRODUCED)->where('guard_name', self::GUARD)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
