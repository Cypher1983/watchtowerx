<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\MonitoredSystem;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBeacon
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Beacon-Token');

        if (! $token) {
            Log::warning('Beacon request rejected — missing X-Beacon-Token header', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Beacon not recognized'], 401);
        }

        $server = MonitoredSystem::where('api_token', MonitoredSystem::hashApiToken($token))->first();

        if (! $server) {
            Log::warning('Beacon request rejected — unrecognized token', [
                'ip' => $request->ip(),
                'token_hint' => substr($token, 0, 8).'…',
            ]);

            return response()->json(['message' => 'Beacon not recognized'], 401);
        }

        if (! $server->enable_beaconx_monitoring) {
            Log::warning('Beacon request rejected — monitoring disabled for system', [
                'server_id' => $server->id,
                'server_name' => $server->name,
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Beacon not recognized'], 401);
        }

        $request->attributes->set('beacon_server', $server);

        return $next($request);
    }
}
