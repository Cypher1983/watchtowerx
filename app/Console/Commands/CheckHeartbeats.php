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

        // Load candidates then apply per-system silence threshold in PHP to avoid raw SQL.
        // Resolution order: per-system column → global configs row → hardcoded safety net (5 min).
        $globalThreshold = (int) app_config('beacon_silence_threshold_minutes', 5);

        $silentServers = MonitoredSystem::where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->get()
            ->filter(function (MonitoredSystem $server) use ($globalThreshold) {
                $threshold = $server->beacon_silence_threshold_minutes ?? $globalThreshold;
                return is_null($server->last_beacon_at)
                    || $server->last_beacon_at->lessThan(now()->subMinutes($threshold));
            });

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
