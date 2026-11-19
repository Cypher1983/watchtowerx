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
        $globalThreshold = (int) app_config('beacon_silence_threshold_minutes', MonitoredSystem::DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES);

        $candidates = MonitoredSystem::where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->get();

        Log::info('Heartbeat check started', [
            'candidates'       => $candidates->count(),
            'global_threshold' => $globalThreshold,
        ]);

        $now = now();

        $silentServers = $candidates->filter(
            fn (MonitoredSystem $server) => $server->isBeaconSilent($globalThreshold, $now)
        );

        // Beacon marked down but now current — it recovered. Keyed on the beacon signal
        // only, so an HTTP outage on a hybrid system is never "recovered" here.
        $recoveredServers = $candidates->filter(function (MonitoredSystem $server) use ($silentServers) {
            if ($server->beacon_online !== false) {
                return false; // beacon not down
            }
            if ($silentServers->contains($server)) {
                return false; // still silent
            }
            return !is_null($server->last_beacon_at);
        });

        if ($silentServers->isEmpty() && $recoveredServers->isEmpty()) {
            Log::info('Heartbeat check completed — all beacons current', [
                'candidates' => $candidates->count(),
            ]);
            return 0;
        }

        if ($silentServers->isNotEmpty()) {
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
                $urlMonitorService->handleHeartbeatSilent($server);
            }
        }

        if ($recoveredServers->isNotEmpty()) {
            Log::info('Beacon recoveries detected', [
                'count'   => $recoveredServers->count(),
                'servers' => $recoveredServers->map(fn (MonitoredSystem $s) => [
                    'id'             => $s->id,
                    'name'           => $s->name,
                    'last_beacon_at' => $s->last_beacon_at?->toISOString(),
                ])->values()->all(),
            ]);

            foreach ($recoveredServers as $server) {
                $urlMonitorService->handleBeaconRecovery($server);
            }
        }

        Log::info('Heartbeat check completed', [
            'silent_processed'    => $silentServers->count(),
            'recovered_processed' => $recoveredServers->count(),
        ]);

        return 0;
    }
}
