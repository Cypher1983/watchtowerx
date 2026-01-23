<?php

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use Illuminate\Console\Command;

class CheckHeartbeats extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:check-heartbeats';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check and update server heartbeats';

    /**
     * Execute the console command.
     */
    // app/Console/Commands/CheckHeartbeats.php
    public function handle()
    {
        // If a server hasn't pinged in 5 minutes, mark it offline
        $silentServers = MonitoredSystem::where('is_online', true)
            ->where('last_beacon_at', '<', now()->subMinutes(5))
            ->get();

        foreach ($silentServers as $server) {
            $server->update(['is_online' => false]);

            // Notify via Telegram/Email
            // Notification::send(User::all(), new \App\Notifications\ServerOffline($server));
        }
    }
}