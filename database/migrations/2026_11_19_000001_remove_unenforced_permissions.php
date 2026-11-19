<?php

declare(strict_types=1);

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * These permissions were shown in the role editor but no code ever checked them
 * (no reports, backups or log-viewer features exist; exports and profile actions
 * are governed by other permissions), so granting or revoking them did nothing.
 * Removing them also removes their role grants; down() restores both exactly as
 * they were on prod.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const REMOVED = [
        'export errors', 'export alerts', 'export scheduled tasks', 'export telegram activity',
        'export email processing', 'export telegram settings', 'export reports', 'view reports',
        'view profile', 'update profile', 'delete profile',
        'manage errors', 'manage alerts', 'manage monitored systems', 'manage scheduled tasks',
        'manage roles', 'manage users', 'manage system settings', 'manage system administration',
        'view system logs', 'manage backups',
    ];

    /** Non-admin grants of the removed permissions as they were on prod (admin had all). */
    private const PREVIOUS_GRANTS = [
        'manager' => [
            'export errors', 'export alerts', 'export scheduled tasks', 'export telegram activity',
            'export email processing', 'export telegram settings', 'export reports', 'view reports',
            'view profile', 'update profile', 'delete profile',
        ],
        'viewer' => [
            'export errors', 'export alerts', 'export scheduled tasks', 'export telegram activity',
            'export email processing', 'export telegram settings', 'export reports', 'view reports',
            'view profile', 'update profile',
        ],
    ];

    public function up(): void
    {
        Permission::whereIn('name', self::REMOVED)->where('guard_name', self::GUARD)->get()
            ->each(fn (Permission $permission) => $permission->delete());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::REMOVED as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        Role::where('name', 'admin')->where('guard_name', self::GUARD)->first()?->givePermissionTo(self::REMOVED);

        foreach (self::PREVIOUS_GRANTS as $roleName => $permissions) {
            Role::where('name', $roleName)->where('guard_name', self::GUARD)->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
