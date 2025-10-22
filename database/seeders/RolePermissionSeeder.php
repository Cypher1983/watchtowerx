<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Create permissions
        $permissions = [
            // Monitored Systems
            'view monitored systems',
            'manage monitored systems',
            
            // Alerts
            'view alerts',
            'manage alerts',
            
            // Scheduled Tasks
            'view scheduled tasks',
            'manage scheduled tasks',
            
            // Users
            'manage users',
            
            // Roles
            'manage roles',

            //errors
            'view errors',
            'manage errors',

            // System Settings
            'manage system settings',
            
            // Dashboard
            'view dashboard',
            
            // Reports
            'view reports',
            'export reports',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // Create roles and assign permissions
        
        // Admin role - can do everything
        $adminRole = Role::where('name', 'admin')->first();
        if (!$adminRole) {
            $adminRole = Role::create(['name' => 'admin']);
        }
        $adminRole->syncPermissions(Permission::all());

        // Manager role - can manage most things but not users/system settings
        $managerRole = Role::where('name', 'manager')->first();
        if (!$managerRole) {
            $managerRole = Role::create(['name' => 'manager']);
        }
        $managerRole->syncPermissions([
            'view monitored systems',
            'manage monitored systems',
            'view alerts',
            'manage alerts',
            'view scheduled tasks',
            'view errors', // Add view errors permission for managers
            'view dashboard',
            'view reports',
            'export reports',
        ]);

        // Viewer role - read-only access
        $viewerRole = Role::where('name', 'viewer')->first();
        if (!$viewerRole) {
            $viewerRole = Role::create(['name' => 'viewer']);
        }
        $viewerRole->syncPermissions([
            'view monitored systems',
            'view alerts',
            'view dashboard',
            'view reports',
        ]);

        // Create a default admin user if it doesn't exist
        $adminUser = User::firstOrCreate(
            ['email' => 'admin@watchtowerx.com'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        $adminUser->assignRole('admin');

        // Create a default manager user
        $managerUser = User::firstOrCreate(
            ['email' => 'manager@watchtowerx.com'],
            [
                'name' => 'System Manager',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        $managerUser->assignRole('manager');

        // Create a default viewer user
        $viewerUser = User::firstOrCreate(
            ['email' => 'viewer@watchtowerx.com'],
            [
                'name' => 'System Viewer',
                'password' => Hash::make('password123'),
                'email_verified_at' => now(),
            ]
        );

        $viewerUser->assignRole('viewer');

        $this->command->info('Roles and permissions created successfully!');
        $this->command->info('Default users created:');
        $this->command->info('Admin: admin@watchtowerx.com / password123');
        $this->command->info('Manager: manager@watchtowerx.com / password123');
        $this->command->info('Viewer: viewer@watchtowerx.com / password123');
    }
}
