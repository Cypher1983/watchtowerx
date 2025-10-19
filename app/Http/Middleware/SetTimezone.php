<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Carbon\Carbon;

class SetTimezone
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Set the timezone for Carbon globally
        $timezone = config('app.timezone', 'UTC');
        
        // Set PHP's default timezone
        date_default_timezone_set($timezone);
        
        // Set Carbon's default timezone for this request
        Carbon::setTimezone($timezone);

        return $next($request);
    }
}