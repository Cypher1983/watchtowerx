<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckHeartbeats extends Command
{
    protected $signature = 'app:check-heartbeats';

    protected $description = 'Check and update server heartbeats';

    public function handle(UrlMonitorService $urlMonitorService): int
    {
        // Load candidates then apply per-system silence threshold in PHP to avoid raw SQL.
        // Resolution order: per-system column → global configs row → hardcoded safety net (5 min).
        $globalThreshold = (int) app_config('beacon_silence_threshold_minutes', 5);

        $candidates = MonitoredSystem::where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->get();

        Log::info('Heartbeat check started', [
            'candidates'       => $candidates->count(),
            'global_threshold' => $globalThreshold,
        ]);

        $silentServers = $candidates->filter(function (MonitoredSystem $server) use ($globalThreshold) {
            $threshold = $server->beacon_silence_threshold_minutes ?? $globalThreshold;
            return is_null($server->last_beacon_at)
                || $server->last_beacon_at->lessThan(now()->subMinutes($threshold));
        });

        if ($silentServers->isEmpty()) {
            Log::info('Heartbeat check completed — all beacons current', [
                'candidates' => $candidates->count(),
            ]);
            return 0;
        }

        Log::warning('Silent beacons detected', [
            'count'   => $silentServers->count(),
            'servers' => $silentServers->map(fn (MonitoredSystem $s) => [
                'id'             => $s->id,
                'name'           => $s->name,
                'last_beacon_at' => $s->last_beacon_at?->toISOString(),
                'threshold_min'  => $s->beacon_silence_threshold_minutes ?? $globalThreshold,
            ])->values()->all(),
        ]);

        foreach ($silentServers as $server) {
            // Beacon silence is the failure signal — skip HTTP verification.
            // A site can respond to HTTP while the beacon agent is dead.
            $urlMonitorService->handleHeartbeatSilent($server);
        }

        Log::info('Heartbeat check completed', [
            'silent_processed' => $silentServers->count(),
        ]);

        return 0;
    }
}
