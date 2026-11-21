<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;

class TestAdminAccess extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:test-access {--user-id=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test admin access to various resources';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $userId = $this->option('user-id');
        
        if ($userId) {
            $user = User::find($userId);
            if (!$user) {
                $this->error("User with ID {$userId} not found.");
                return Command::FAILURE;
            }
        } else {
            // Get the first admin user
            $user = User::role('admin')->first();
            if (!$user) {
                $this->error('No admin users found.');
                return Command::FAILURE;
            }
        }

        $this->info("Testing access for: {$user->name} ({$user->email})");
        $this->info("Is Admin: " . ($user->isAdmin() ? 'Yes' : 'No'));
        $this->newLine();

        // Test permissions
        $tests = [
            // User Management
            ['User Management - View Any', 'viewAny', User::class],
            ['User Management - Create', 'create', User::class],
            
            // Alerts
            ['Alerts - View Any', 'viewAny', Alert::class],
            ['Alerts - Create', 'create', Alert::class],
            
            // Monitored Systems  
            ['Monitored Systems - View Any', 'viewAny', MonitoredSystem::class],
            ['Monitored Systems - Create', 'create', MonitoredSystem::class],
            
            // Scheduled Tasks
            ['Scheduled Tasks - View Any', 'viewAny', ScheduledTask::class],
            ['Scheduled Tasks - Create', 'create', ScheduledTask::class],
        ];

        $results = [];
        foreach ($tests as [$description, $ability, $model]) {
            $allowed = Gate::forUser($user)->allows($ability, $model);
            $results[] = [$description, $allowed ? '✓ Allowed' : '✗ Denied'];
        }

        $this->table(['Permission', 'Status'], $results);

        // Test helper methods
        $this->newLine();
        $this->info('Helper Method Tests:');
        $helperTests = [
            ['canManage("users")', $user->canManage('users')],
            ['canView("alerts")', $user->canView('alerts')],
            ['canManage("monitored systems")', $user->canManage('monitored systems')],
            ['canView("scheduled tasks")', $user->canView('scheduled tasks')],
        ];

        foreach ($helperTests as [$method, $result]) {
            $this->line("{$method}: " . ($result ? '✓ True' : '✗ False'));
        }

        return Command::SUCCESS;
    }
}
