<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class LoginAsAdmin extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:login-details';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show admin user login details';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $adminUser = User::whereHas('roles', function ($query) {
            $query->where('name', 'admin');
        })->first();

        if (!$adminUser) {
            $this->error('No admin user found!');
            return 1;
        }

        $this->info('Admin User Login Details:');
        $this->line('Email: ' . $adminUser->email);
        $this->line('Name: ' . $adminUser->name);
        
        $this->newLine();
        $this->warn('Use these credentials to log in as admin and access the dashboard.');
        $this->warn('Note: You may need to reset the password if you don\'t know it.');
        
        return 0;
    }
}
