<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBeacon
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $token = $request->header('X-Beacon-Token');
        $server = \App\Models\MonitoredSystem::where('api_token', $token)->first();

        if (!$server || !$server->enable_beaconx_monitoring) {
            return response()->json(['message' => 'Beacon not recognized'], 401);
        }

        // Share the server with the controller
        $request->attributes->set('beacon_server', $server);
        return $next($request);
    }
}
