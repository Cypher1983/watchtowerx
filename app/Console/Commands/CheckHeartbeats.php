<?php

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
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
    public function handle(UrlMonitorService $urlMonitorService)
    {
        // $this->info('Starting heartbeat check...');

        // Find servers with BeaconX monitoring enabled that haven't pinged in 5 minutes
        $silentServers = MonitoredSystem::where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->where(function ($query) {
                $query->whereNull('last_beacon_at')
                    ->orWhere('last_beacon_at', '<', now()->subMinutes(5));
            })
            ->get();

        if ($silentServers->isEmpty()) {
            // $this->info('No silent servers found. All heartbeats are current.');
            return 0;
        }

        // $this->info("Found {$silentServers->count()} server(s) with missed heartbeats.");

        foreach ($silentServers as $server) {
            // $this->line("Checking {$server->name} ({$server->url})...");

            // Use UrlMonitorService to actively check the site
            // This will handle all status updates, logging, and notifications
            $result = $urlMonitorService->monitorSite($server);

            if ($result['status'] === 'Up') {
                // $this->info("✓ {$server->name} is actually online (beacon missed but site is up)");
            } else {
                // $this->warn("✗ {$server->name} is confirmed offline: {$result['error']}");
            }
        }

        // $this->info('Heartbeat check completed.');
        return 0;
    }
}
