<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ResetAdminPassword extends Command
{
    private const MIN_PASSWORD_LENGTH = 12;

    private const GENERATED_PASSWORD_LENGTH = 24;

    /**
     * Without --password a strong random password is generated, so the command
     * can never leave the admin account on a guessable default.
     *
     * @var string
     */
    protected $signature = 'admin:reset-password
                            {--email= : Which admin; required when there is more than one}
                            {--password= : New password (min 12 characters); omit to generate one}';

    protected $description = 'Reset an admin user password';

    public function handle(): int
    {
        $admins = User::whereHas('roles', fn ($query) => $query->where('name', 'admin'))
            ->when($this->option('email'), fn ($query, string $email) => $query->where('email', $email))
            ->get();

        if ($admins->count() !== 1) {
            $this->error($admins->isEmpty()
                ? 'No matching admin user found.'
                : 'More than one admin user exists; choose one with --email.');

            return self::FAILURE;
        }

        $adminUser = $admins->first();

        $password = $this->option('password') ?: Str::password(self::GENERATED_PASSWORD_LENGTH);

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $this->error('The password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.');

            return self::FAILURE;
        }

        $adminUser->password = Hash::make($password);
        $adminUser->save();

        $this->info('Admin password reset successfully!');
        $this->line('Email: '.$adminUser->email);
        $this->line('Password: '.$password);
        $this->newLine();
        $this->warn('Log in with these credentials and change the password immediately.');

        return self::SUCCESS;
    }
}
