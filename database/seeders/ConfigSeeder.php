<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Config;

class ConfigSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Create the default config record if it doesn't exist
        if (!Config::first()) {
            Config::create([
                'send_monitored_site_email' => true,
                'send_monitored_site_notifications' => true,
                'telegram_disabled' => false,
                'url_monitor_timeout_seconds' => 15,
            ]);
        }
    }
}
