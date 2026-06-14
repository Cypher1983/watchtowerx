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
            // Beacon silence is the failure signal — skip HTTP verification.
            // A site can respond to HTTP while the beacon agent is dead.
            $urlMonitorService->handleHeartbeatSilent($server);
        }

        // $this->info('Heartbeat check completed.');
        return 0;
    }
}
