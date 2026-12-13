<?php

declare(strict_types=1);

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Assigning a Resolv ticket and changing its status or priority from
 * WatchTowerX acts in Resolv under the user's own name, so it starts
 * admin-only; admins grant it to other roles on the Roles page. Only adds.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const PERMISSION = 'manage resolv tickets';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => self::GUARD]);

        Role::where('name', 'admin')->where('guard_name', self::GUARD)->first()
            ?->givePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISSION)->where('guard_name', self::GUARD)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
