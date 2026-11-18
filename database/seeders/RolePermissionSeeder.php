<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission as P;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    private const GUARD = 'web';

    /**
     * Default grants for non-admin roles. Admin always receives every permission.
     *
     * @var array<string, list<P>>
     */
    private const ROLE_PERMISSIONS = [
        'manager' => [
            P::ViewDashboard,

            P::ViewMonitoredSystems, P::CreateMonitoredSystems, P::UpdateMonitoredSystems,
            P::DeleteMonitoredSystems, P::RestoreMonitoredSystems, P::ToggleMonitoredSystems,
            P::ExportMonitoredSystems, P::RegenerateBeaconTokens,

            P::ViewIsps, P::CreateIsps, P::UpdateIsps, P::DeleteIsps, P::ToggleIsps, P::ExportIsps,

            P::ViewErrors, P::CreateErrors, P::UpdateErrors, P::DeleteErrors, P::ExportErrors,

            P::ViewAlerts, P::CreateAlerts, P::UpdateAlerts, P::DeleteAlerts, P::ExportAlerts,
            P::ViewAlertContacts,

            P::ViewScheduledTasks, P::CreateScheduledTasks, P::UpdateScheduledTasks,
            P::DeleteScheduledTasks, P::ToggleScheduledTasks, P::ExecuteScheduledTasks,
            P::ExportScheduledTasks,

            P::ViewTelegramActivity, P::ExportTelegramActivity,
            P::ViewEmailProcessing, P::ExportEmailProcessing,

            P::ViewTelegramSettings, P::CreateTelegramSettings, P::UpdateTelegramSettings,
            P::DeleteTelegramSettings, P::ToggleTelegramSettings, P::ExportTelegramSettings,

            P::ViewSystemSettings,

            P::ViewProfile, P::UpdateProfile, P::DeleteProfile,

            P::ViewReports, P::ExportReports,
        ],
        'viewer' => [
            P::ViewDashboard,
            P::ViewMonitoredSystems, P::ExportMonitoredSystems,
            P::ViewIsps, P::ExportIsps,
            P::ViewErrors, P::ExportErrors,
            P::ViewAlerts, P::ExportAlerts,
            P::ViewAlertContacts,
            P::ViewScheduledTasks, P::ExportScheduledTasks,
            P::ViewTelegramActivity, P::ExportTelegramActivity,
            P::ViewEmailProcessing, P::ExportEmailProcessing,
            P::ViewTelegramSettings, P::ExportTelegramSettings,
            P::ViewSystemSettings,
            P::ViewProfile, P::UpdateProfile,
            P::ViewReports, P::ExportReports,
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (P::values() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => self::GUARD]);
        }

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => self::GUARD])
            ->syncPermissions(P::values());

        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => self::GUARD])
                ->syncPermissions(array_map(fn (P $permission) => $permission->value, $permissions));
        }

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
