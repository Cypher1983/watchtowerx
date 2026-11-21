<?php

declare(strict_types=1);

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Server permissions mirror the monitored-system ones: every role that may view,
 * create, update or delete monitored systems gets the same right on servers.
 * Admins get all of them. Only adds.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    /** New server permission => monitored-system permission it mirrors. */
    private const MIRRORS = [
        'view servers' => 'view monitored systems',
        'create servers' => 'create monitored systems',
        'update servers' => 'update monitored systems',
        'delete servers' => 'delete monitored systems',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::MIRRORS) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        Role::where('name', 'admin')->where('guard_name', self::GUARD)->first()
            ?->givePermissionTo(array_keys(self::MIRRORS));

        foreach (self::MIRRORS as $new => $existing) {
            Role::where('guard_name', self::GUARD)
                ->whereHas('permissions', fn ($query) => $query->where('name', $existing))
                ->get()
                ->each(fn (Role $role) => $role->givePermissionTo($new));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::MIRRORS))->where('guard_name', self::GUARD)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
