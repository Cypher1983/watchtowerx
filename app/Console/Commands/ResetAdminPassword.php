<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetAdminPassword extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:reset-password {--password=admin123}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset admin user password';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $adminUser = User::whereHas('roles', function ($query) {
            $query->where('name', 'admin');
        })->first();

        if (!$adminUser) {
            $this->error('No admin user found!');
            return 1;
        }

        $password = $this->option('password');
        $adminUser->password = Hash::make($password);
        $adminUser->save();

        $this->info('Admin password reset successfully!');
        $this->line('Email: ' . $adminUser->email);
        $this->line('Password: ' . $password);
        
        $this->newLine();
        $this->warn('Please log in using these credentials and change the password immediately.');
        
        return 0;
    }
}
