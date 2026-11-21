<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;

class HandleIframeEmbedding
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     */
    public function handle(Request $request, Closure $next): \Symfony\Component\HttpFoundation\Response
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

        // Only the configured origins may frame the app. With none configured it may
        // only frame itself: allowing any site would expose every page to clickjacking.
        $frameAncestors = trim("'self' ".implode(' ', array_map('trim', $allowedOrigins)));
        $response->headers->set('Content-Security-Policy', "frame-ancestors {$frameAncestors}");

        return $response;
    }
}
