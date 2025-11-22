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

        // Create permissions - Comprehensive permission structure
        $permissions = [
            // Dashboard & Overview
            'view dashboard',

            // Monitored Systems - Full CRUD with specific actions
            'view monitored systems',
            'create monitored systems',
            'update monitored systems',
            'delete monitored systems',
            'toggle monitored systems',
            'export monitored systems',

            // ISPs - Full CRUD with specific actions
            'view isps',
            'create isps',
            'update isps',
            'delete isps',
            'toggle isps',
            'export isps',

            // Errors - Full CRUD with specific actions
            'view errors',
            'create errors',
            'update errors',
            'delete errors',
            'export errors',

            // Alerts - Full CRUD with specific actions
            'view alerts',
            'create alerts',
            'update alerts',
            'delete alerts',
            'export alerts',

            // Scheduled Tasks - Full CRUD with specific actions
            'view scheduled tasks',
            'create scheduled tasks',
            'update scheduled tasks',
            'delete scheduled tasks',
            'toggle scheduled tasks',
            'execute scheduled tasks',
            'export scheduled tasks',

            // User Management - Full CRUD with role management
            'view users',
            'create users',
            'update users',
            'delete users',
            'manage user roles',
            'export users',

            // Role Management - Full CRUD with permission management
            'view roles',
            'create roles',
            'update roles',
            'delete roles',
            'manage role permissions',
            'export roles',

            // Communication & Activity Logs
            'view telegram activity',
            'export telegram activity',
            'view email processing',
            'export email processing',

            // Telegram Settings - Full CRUD with specific actions
            'view telegram settings',
            'create telegram settings',
            'update telegram settings',
            'delete telegram settings',
            'toggle telegram settings',
            'export telegram settings',

            // System Settings & Configuration
            'view system settings',
            'update system settings',

            // Profile Management (self-service)
            'view profile',
            'update profile',
            'delete profile',

            // Reports & Analytics
            'view reports',
            'export reports',

            // System Administration
            'manage system administration',
            'view system logs',
            'manage backups',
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

        // Manager role - can manage most things but not users/roles/system admin
        $managerRole = Role::where('name', 'manager')->first();
        if (!$managerRole) {
            $managerRole = Role::create(['name' => 'manager']);
        }
        $managerRole->syncPermissions([
            // Dashboard & Overview
            'view dashboard',

            // Monitored Systems - Full access
            'view monitored systems',
            'create monitored systems',
            'update monitored systems',
            'delete monitored systems',
            'toggle monitored systems',
            'export monitored systems',

            // ISPs - Full access
            'view isps',
            'create isps',
            'update isps',
            'delete isps',
            'toggle isps',
            'export isps',

            // Errors - Full access
            'view errors',
            'create errors',
            'update errors',
            'delete errors',
            'export errors',

            // Alerts - Full access
            'view alerts',
            'create alerts',
            'update alerts',
            'delete alerts',
            'export alerts',

            // Scheduled Tasks - Full access
            'view scheduled tasks',
            'create scheduled tasks',
            'update scheduled tasks',
            'delete scheduled tasks',
            'toggle scheduled tasks',
            'execute scheduled tasks',
            'export scheduled tasks',

            // Communication & Activity Logs
            'view telegram activity',
            'export telegram activity',
            'view email processing',
            'export email processing',

            // Telegram Settings - Full access
            'view telegram settings',
            'create telegram settings',
            'update telegram settings',
            'delete telegram settings',
            'toggle telegram settings',
            'export telegram settings',

            // System Settings - View only
            'view system settings',

            // Profile Management
            'view profile',
            'update profile',
            'delete profile',

            // Reports & Analytics
            'view reports',
            'export reports',
        ]);

        // Viewer role - read-only access to monitoring data
        $viewerRole = Role::where('name', 'viewer')->first();
        if (!$viewerRole) {
            $viewerRole = Role::create(['name' => 'viewer']);
        }
        $viewerRole->syncPermissions([
            // Dashboard & Overview
            'view dashboard',

            // Monitored Systems - View only
            'view monitored systems',
            'export monitored systems',

            // ISPs - View only
            'view isps',
            'export isps',

            // Errors - View only
            'view errors',
            'export errors',

            // Alerts - View only
            'view alerts',
            'export alerts',

            // Scheduled Tasks - View only
            'view scheduled tasks',
            'export scheduled tasks',

            // Communication & Activity Logs - View only
            'view telegram activity',
            'export telegram activity',
            'view email processing',
            'export email processing',

            // Telegram Settings - View only
            'view telegram settings',
            'export telegram settings',

            // System Settings - View only
            'view system settings',

            // Profile Management
            'view profile',
            'update profile',

            // Reports & Analytics - View only
            'view reports',
            'export reports',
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
