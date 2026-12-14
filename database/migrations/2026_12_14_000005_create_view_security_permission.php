<?php

declare(strict_types=1);

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fleet-wide security findings are sensitive and start admin-only.
 * This migration only adds permission state; it never removes existing access.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const PERMISSION = 'view security';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate([
            'name' => self::PERMISSION,
            'guard_name' => self::GUARD,
        ]);

        Role::where('name', 'admin')
            ->where('guard_name', self::GUARD)
            ->first()
            ?->givePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISSION)
            ->where('guard_name', self::GUARD)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
