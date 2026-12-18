<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Splits actions on a site out of "update monitored systems" into their own
 * permissions. Every role that holds update today gets them all, so nobody
 * loses an action; afterwards a role can have them without editing sites.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const SOURCE = 'update monitored systems';

    private const PERMISSIONS = [
        'manage maintenance',
        'run site checks',
        'notify isps',
        'manage outage tickets',
        'manage cron jobs',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        $source = Permission::where('name', self::SOURCE)->where('guard_name', self::GUARD)->first();

        foreach ($source === null ? [] : $source->roles as $role) {
            $role->givePermissionTo(self::PERMISSIONS);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)
            ->where('guard_name', self::GUARD)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
