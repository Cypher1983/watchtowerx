<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Permission as PermissionName;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use App\Models\Role;

class EnsureAdminPermissions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:ensure-permissions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ensure all admin users have all permissions assigned';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Ensuring admin permissions...');

        // Get or create admin role
        $adminRole = Role::firstOrCreate(['name' => 'admin']);

        // Every permission the app checks is defined in the Permission enum.
        foreach (PermissionName::values() as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $this->line("Ensured permission: {$permissionName}");
        }

        // Assign ALL permissions in the database to admin role (not just the ones above)
        // Using all() ensures existing permissions are never accidentally removed when
        // this list is extended in future changes.
        $adminRole->syncPermissions(Permission::all());
        $this->info('All permissions assigned to admin role.');

        // Ensure all admin users have the admin role
        $adminUsers = User::role('admin')->get();
        
        if ($adminUsers->isEmpty()) {
            $this->warn('No admin users found. You may need to assign the admin role to a user.');
        } else {
            foreach ($adminUsers as $user) {
                // Ensure they have the admin role (should already have it)
                if (!$user->hasRole('admin')) {
                    $user->assignRole('admin');
                }
                $this->line("Ensured admin access for: {$user->name} ({$user->email})");
            }
        }

        $this->info('Admin permissions setup complete!');

        // Show summary
        $this->newLine();
        $this->info('Summary:');
        $this->table(
            ['Permission', 'Assigned to Admin Role'],
            collect(PermissionName::values())->map(fn($perm) => [$perm, '✓'])
        );

        $this->newLine();
        $this->info("Total admin users: " . $adminUsers->count());

        return Command::SUCCESS;
    }
}
