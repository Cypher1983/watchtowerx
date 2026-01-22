<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

class HandleIframeEmbedding
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Add CORS headers for iframe embedding
        $allowedOrigins = Config::get('cors.allowed_origins', []);
        $origin = $request->headers->get('origin');

        if ($origin && in_array($origin, $allowedOrigins)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, X-CSRF-TOKEN, X-Requested-With');
        }

        // Remove X-Frame-Options to allow iframe embedding
        $response->headers->remove('X-Frame-Options');

        // Use Content-Security-Policy frame-ancestors instead for better control
        if (!empty($allowedOrigins)) {
            $frameAncestors = implode(' ', $allowedOrigins);
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self' {$frameAncestors}");
        } else {
            // If no origins configured, allow any iframe embedding (less secure)
            $response->headers->set('Content-Security-Policy', "frame-ancestors *");
        }

        return $response;
    }
}
