<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use App\Models\Role;
use Spatie\Permission\Models\Permission;

class PolicySummary extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:policy-summary';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show a summary of the current policy and role structure';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('🔐 POLICY & ROLE SUMMARY');
        $this->line('═══════════════════════════════════════');
        $this->newLine();

        // Admin Access Overview
        $this->info('👑 ADMIN ACCESS:');
        $this->line('• Admin users have FULL ACCESS to everything');
        $this->line('• All policies extend BasePolicy with admin bypass');
        $this->line('• Admin role automatically granted all permissions');
        $this->newLine();

        // Current Roles
        $this->info('🎭 CURRENT ROLES:');
        $roles = Role::with('permissions')->get();
        foreach ($roles as $role) {
            $this->line("• {$role->name}: " . $role->permissions->count() . " permissions");
        }
        $this->newLine();

        // Current Permissions
        $this->info('🔑 CURRENT PERMISSIONS:');
        $permissions = Permission::all();
        foreach ($permissions as $permission) {
            $this->line("• {$permission->name}");
        }
        $this->newLine();

        // Policy Structure
        $this->info('📋 POLICY STRUCTURE:');
        $policies = [
            'UserPolicy' => 'User Management (CRUD + Role Management)',
            'AlertPolicy' => 'Alert Management (View, Create, Manage, Acknowledge)',
            'MonitoredSystemPolicy' => 'Monitored System Management (CRUD + Toggle Active)',
            'ScheduledTaskPolicy' => 'Scheduled Task Management (CRUD + Toggle Enabled)',
        ];
        
        foreach ($policies as $policy => $description) {
            $this->line("• {$policy}: {$description}");
        }
        $this->newLine();

        // User Distribution
        $this->info('👥 USER DISTRIBUTION:');
        $userStats = [
            'Total Users' => User::count(),
            'Admin Users' => User::role('admin')->count(),
            'Manager Users' => User::role('manager')->count(),
            'Viewer Users' => User::role('viewer')->count(),
            'Users with No Roles' => User::doesntHave('roles')->count(),
            'Active Users' => User::where('is_active', true)->count(),
        ];

        foreach ($userStats as $stat => $count) {
            $this->line("• {$stat}: {$count}");
        }
        $this->newLine();

        // Access Matrix
        $this->info('📊 ACCESS MATRIX:');
        $this->table(
            ['Resource', 'Admin', 'Manager', 'Viewer', 'No Role'],
            [
                ['Users', '✓ Full', '✗ None', '✗ None', '✗ None'],
                ['Alerts', '✓ Full', '✓ View/Create', '✓ View Only', '✗ None'],
                ['Monitored Systems', '✓ Full', '✓ View/Create', '✓ View Only', '✗ None'],
                ['Scheduled Tasks', '✓ Full', '✓ View Only', '✗ None', '✗ None'],
            ]
        );

        $this->newLine();
        $this->info('💡 KEY FEATURES:');
        $this->line('• BasePolicy with admin bypass in before() method');
        $this->line('• Helper methods in User model (isAdmin, canManage, canView)');
        $this->line('• EnsureAdminAccess middleware available');
        $this->line('• Commands: admin:ensure-permissions, admin:test-access');
        
        return Command::SUCCESS;
    }
}
