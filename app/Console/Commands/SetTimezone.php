<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SystemServices\TimezoneService;

class SetTimezone extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'timezone:set {timezone?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set the application timezone';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $timezone = $this->argument('timezone');

        if (!$timezone) {
            $this->showCurrentTimezone();
            $this->showAvailableTimezones();
            $timezone = $this->ask('Please enter the timezone you want to set');
        }

        if (!$this->isValidTimezone($timezone)) {
            $this->error("Invalid timezone: {$timezone}");
            $this->info('Please use one of the valid timezone identifiers.');
            $this->showAvailableTimezones();
            return 1;
        }

        $this->updateEnvFile($timezone);
        $this->info("Timezone set to: {$timezone}");
        $this->info('Please restart your application for the changes to take effect.');

        return 0;
    }

    /**
     * Show the current timezone
     */
    protected function showCurrentTimezone(): void
    {
        $current = TimezoneService::getAppTimezone();
        $this->info("Current timezone: {$current}");
        $this->info("Current time: " . TimezoneService::now('Y-m-d H:i:s T'));
        $this->line('');
    }

    /**
     * Show available timezones
     */
    protected function showAvailableTimezones(): void
    {
        $this->info('Common timezones:');
        foreach (TimezoneService::getCommonTimezones() as $identifier => $description) {
            $this->line("  {$identifier} - {$description}");
        }
        $this->line('');
        $this->info('For a complete list of timezones, visit: https://www.php.net/manual/en/timezones.php');
        $this->line('');
    }

    /**
     * Check if timezone is valid
     */
    protected function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, timezone_identifiers_list());
    }

    /**
     * Update the .env file with the new timezone
     */
    protected function updateEnvFile(string $timezone): void
    {
        $envFile = base_path('.env');
        
        if (!file_exists($envFile)) {
            $this->error('.env file not found. Please create one from .env.example');
            return;
        }

        $envContent = file_get_contents($envFile);
        
        if (strpos($envContent, 'APP_TIMEZONE=') !== false) {
            // Update existing APP_TIMEZONE
            $envContent = preg_replace('/APP_TIMEZONE=.*/', "APP_TIMEZONE={$timezone}", $envContent);
        } else {
            // Add APP_TIMEZONE after APP_URL or at the end
            if (strpos($envContent, 'APP_URL=') !== false) {
                $envContent = preg_replace('/(APP_URL=.*\n)/', "$1APP_TIMEZONE={$timezone}\n", $envContent);
            } else {
                $envContent .= "\nAPP_TIMEZONE={$timezone}\n";
            }
        }

        file_put_contents($envFile, $envContent);
    }
}