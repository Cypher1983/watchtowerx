<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application; set by proxies().
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * app.trusted_proxies (TRUSTED_PROXIES): comma-separated IPs/CIDRs of the reverse proxies in front of
     * the app, or * (the default, kept for compatibility). With *, any client can
     * set X-Forwarded-For/Host/Proto, i.e. spoof its IP (dodging per-IP throttles)
     * and the host used in generated links; list the real proxies to prevent that.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies(): array|string
    {
        $configured = trim((string) config('app.trusted_proxies', '*'));

        if ($configured === '*' || $configured === '**') {
            return $configured;
        }

        return array_values(array_filter(array_map('trim', explode(',', $configured))));
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
