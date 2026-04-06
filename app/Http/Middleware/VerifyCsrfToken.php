<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as BaseVerifier;
use Illuminate\Support\Facades\Config;

class VerifyCsrfToken extends BaseVerifier
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        '/v1/report',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, \Closure $next)
    {
        // Skip CSRF verification for the beacon API route
        if ($request->path() === 'v1/report') {
            return $next($request);
        }

        // Skip CSRF verification for login POST requests to allow iframe embedding
        if ($request->isMethod('post') && $request->route() && $request->route()->getName() === 'login') {
            return $next($request);
        }

        // Allow requests that appear to be from allowed iframe origins
        $referer = $request->headers->get('referer');
        $allowedOrigins = Config::get('cors.allowed_origins', []);

        if ($referer && $this->isAllowedOrigin($referer, $allowedOrigins)) {
            return $next($request);
        }

        // Check if this is a POST request with an allowed origin
        $origin = $request->headers->get('origin');
        if ($origin && $this->isAllowedOrigin($origin, $allowedOrigins)) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    /**
     * Check if the origin is in the allowed list.
     *
     * @param string $origin
     * @param array $allowedOrigins
     * @return bool
     */
    protected function isAllowedOrigin($origin, $allowedOrigins)
    {
        $parsedOrigin = parse_url($origin, PHP_URL_HOST);

        foreach ($allowedOrigins as $allowed) {
            if (str_contains($allowed, '*')) {
                // Simple wildcard matching
                $pattern = str_replace('*', '.*', preg_quote($allowed, '/'));
                if (preg_match('/^' . $pattern . '$/', $parsedOrigin)) {
                    return true;
                }
            } elseif ($parsedOrigin === $allowed) {
                return true;
            }
        }

        return false;
    }
}
