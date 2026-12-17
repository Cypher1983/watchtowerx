<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * PHP and session settings BeaconX 9.4+ reports (security.php_config and
 * security.session_config) that weaken an application. The agent runs from
 * the CLI, whose php.ini may differ from the web server's, so display_errors
 * only counts when read from another SAPI; allow_url_include is rarely set
 * apart, and dangerous anywhere.
 */
final class AppSettingsSource implements FindingSource
{
    private const CLI_SAPI = 'cli';

    public function __construct(private readonly AgentFacts $facts) {}

    public function name(): string
    {
        return 'app_settings';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $security = $this->facts->latest($system)['security'] ?? [];

            yield from $this->phpFindings($system, is_array($security['php_config'] ?? null) ? $security['php_config'] : []);
            yield from $this->sessionFindings($system, is_array($security['session_config'] ?? null) ? $security['session_config'] : []);
        }
    }

    /**
     * @param  array<string, mixed>  $php
     * @return list<FindingData>
     */
    private function phpFindings(MonitoredSystem $system, array $php): array
    {
        $findings = [];
        $sapi = is_string($php['sapi'] ?? null) ? $php['sapi'] : null;

        if (($php['allow_url_include'] ?? null) === true) {
            $findings[] = new FindingData(
                subject: $system,
                fingerprint: 'php:allow_url_include',
                severity: 'high',
                title: 'PHP allows including code from URLs (allow_url_include)',
                recommendation: 'Set allow_url_include = Off in php.ini: with it on, a file inclusion bug runs code from any web address.',
                details: ['sapi' => $sapi],
            );
        }

        if (($php['display_errors'] ?? null) === true && $sapi !== null && $sapi !== self::CLI_SAPI) {
            $findings[] = new FindingData(
                subject: $system,
                fingerprint: 'php:display_errors',
                severity: 'medium',
                title: 'PHP shows errors to visitors (display_errors)',
                recommendation: 'Set display_errors = Off in the web server\'s php.ini and log errors instead; they reveal paths and code.',
                details: ['sapi' => $sapi],
            );
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $session
     * @return list<FindingData>
     */
    private function sessionFindings(MonitoredSystem $system, array $session): array
    {
        if ($session === []) {
            return [];
        }

        $findings = [];

        if (($session['secure'] ?? null) !== true && $this->isHttps($system)) {
            $findings[] = new FindingData(
                subject: $system,
                fingerprint: 'session:secure',
                severity: 'medium',
                title: 'The session cookie is not limited to https (SESSION_SECURE_COOKIE)',
                recommendation: 'Set SESSION_SECURE_COOKIE=true and run php artisan config:cache, so the session cookie never travels over plain http.',
                details: ['secure' => $session['secure'] ?? null],
            );
        }

        if (($session['http_only'] ?? null) === false) {
            $findings[] = new FindingData(
                subject: $system,
                fingerprint: 'session:http_only',
                severity: 'medium',
                title: 'Scripts can read the session cookie (http_only off)',
                recommendation: "Set 'http_only' => true in config/session.php, so an injected script cannot steal sessions.",
            );
        }

        if (($session['same_site'] ?? null) === 'none') {
            $findings[] = new FindingData(
                subject: $system,
                fingerprint: 'session:same_site',
                severity: 'low',
                title: 'The session cookie is sent with cross-site requests (SameSite=None)',
                recommendation: "Use 'same_site' => 'lax' in config/session.php unless the app must be used inside other sites.",
            );
        }

        return $findings;
    }

    private function isHttps(MonitoredSystem $system): bool
    {
        return strtolower((string) parse_url((string) $system->url, PHP_URL_SCHEME)) === 'https';
    }
}
