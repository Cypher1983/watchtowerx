<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission as P;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    private const GUARD = 'web';

    private const DEMO_PASSWORD_LENGTH = 20;

    /** @var array<string, array{string, string}> role => [email, name] */
    private const DEMO_USERS = [
        'admin' => ['admin@watchtowerx.com', 'System Administrator'],
        'manager' => ['manager@watchtowerx.com', 'System Manager'],
        'viewer' => ['viewer@watchtowerx.com', 'System Viewer'],
    ];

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
            P::ManageMaintenance, P::RunSiteChecks, P::NotifyIsps, P::ManageOutageTickets, P::ManageCronJobs,

            P::ViewIsps, P::CreateIsps, P::UpdateIsps, P::DeleteIsps, P::ToggleIsps, P::ExportIsps,

            P::ViewServers, P::CreateServers, P::UpdateServers, P::DeleteServers,

            P::ViewErrors, P::CreateErrors, P::UpdateErrors, P::DeleteErrors,

            P::ViewAlerts, P::CreateAlerts, P::UpdateAlerts, P::DeleteAlerts,
            P::ViewAlertContacts,

            P::ViewScheduledTasks, P::CreateScheduledTasks, P::UpdateScheduledTasks,
            P::DeleteScheduledTasks, P::ToggleScheduledTasks, P::ExecuteScheduledTasks,

            P::ViewTelegramActivity,
            P::ViewEmailProcessing,

            P::ViewTelegramSettings, P::CreateTelegramSettings, P::UpdateTelegramSettings,
            P::DeleteTelegramSettings, P::ToggleTelegramSettings,

            P::ViewSystemSettings,
        ],
        'viewer' => [
            P::ViewDashboard,
            P::ViewMonitoredSystems, P::ExportMonitoredSystems,
            P::ViewIsps, P::ExportIsps,
            P::ViewServers,
            P::ViewErrors,
            P::ViewAlerts,
            P::ViewAlertContacts,
            P::ViewScheduledTasks,
            P::ViewTelegramActivity,
            P::ViewEmailProcessing,
            P::ViewTelegramSettings,
            P::ViewSystemSettings,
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

        $this->command?->info('Roles and permissions created successfully!');

        // Demo accounts are a known, guessable entry point; production never gets them.
        if (app()->isProduction()) {
            return;
        }

        foreach (self::DEMO_USERS as $role => [$email, $name]) {
            $this->seedDemoUser($email, $name, $role);
        }
    }

    /**
     * Creates the demo account with a random password, printed once. An existing
     * account keeps its password.
     */
    private function seedDemoUser(string $email, string $name, string $role): void
    {
        $password = Str::password(self::DEMO_PASSWORD_LENGTH);

        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make($password), 'email_verified_at' => now()],
        );
        $user->assignRole($role);

        if ($user->wasRecentlyCreated) {
            $this->command?->info("Demo {$role}: {$email} / {$password}");
        }
    }
}
