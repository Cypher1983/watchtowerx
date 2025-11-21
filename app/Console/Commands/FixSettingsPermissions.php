<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class FixSettingsPermissions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fix-settings-permissions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fix settings permissions for roles and users';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $managerRole = \Spatie\Permission\Models\Role::where('name', 'manager')->first();
        $viewerRole = \Spatie\Permission\Models\Role::where('name', 'viewer')->first();
        
        if ($managerRole) {
            $managerRole->givePermissionTo('view system settings');
            $this->info('Gave view system settings to manager role');
        }
        
        if ($viewerRole) {
            $viewerRole->givePermissionTo('view system settings');
            $this->info('Gave view system settings to viewer role');
        }
        
        // Also ensure admin has all permissions
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'admin')->first();
        if ($adminRole) {
            $adminRole->syncPermissions(\Spatie\Permission\Models\Permission::all());
            $this->info('Synced all permissions to admin role');
        }
        
        $this->info('Settings permissions fixed!');
    }
}
