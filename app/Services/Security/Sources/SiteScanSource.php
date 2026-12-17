<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Models\SiteSecurityScan;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * What the daily security:scan found on each active https site: its TLS
 * setup from the newest scan that connected, its headers, cookies and http
 * redirect from the newest whose http checks worked too. A scan that failed leaves the
 * findings of the last good one in place rather than resolving them, and a
 * site whose URL changed host waits for a scan of the new one.
 */
final class SiteScanSource implements FindingSource
{
    /** Scans older than this are from a site no longer scanned. */
    private const LOOKBACK_DAYS = 3;

    /** Protocols older than TLS 1.2, which browsers no longer accept. */
    private const OUTDATED_PROTOCOLS = ['TLSv1', 'TLSv1.1', 'SSLv3'];

    private const MIN_CIPHER_BITS = 128;

    /** Smallest key size per key type that is still considered strong. */
    private const MIN_KEY_BITS = ['RSA' => 2048, 'DSA' => 2048, 'DH' => 2048, 'EC' => 256];

    /** HSTS shorter than this (180 days) protects too briefly. */
    private const MIN_HSTS_SECONDS = 15_552_000;

    private const SECONDS_PER_DAY = 86_400;

    /** Headers worth sending, by the name the scan keeps, with how people write them. */
    private const EXPECTED_HEADERS = [
        'content-security-policy' => 'Content-Security-Policy',
        'x-content-type-options' => 'X-Content-Type-Options',
    ];

    /** Cookie names that hold a session or a login, which scripts must not read. */
    private const SESSION_COOKIE = '/sess|sid|auth|remember|login/i';

    /** Tokens scripts are meant to read, such as Laravel's XSRF-TOKEN. */
    private const SCRIPT_COOKIE = '/xsrf|csrf/i';

    /** How the scan's version headers are written. */
    private const HEADER_NAMES = [
        'server' => 'Server',
        'x-powered-by' => 'X-Powered-By',
        'x-aspnet-version' => 'X-AspNet-Version',
        'x-aspnetmvc-version' => 'X-AspNetMvc-Version',
        'x-generator' => 'X-Generator',
    ];

    public function name(): string
    {
        return 'site_scan';
    }

    public function collect(): iterable
    {
        $sites = MonitoredSystem::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (MonitoredSystem $site) => $this->httpsHost($site) !== null);

        $scans = $this->newestScans($sites->modelKeys());

        foreach ($sites as $site) {
            $host = (string) $this->httpsHost($site);
            $tls = $scans[$site->id]['tls'] ?? null;
            $http = $scans[$site->id]['http'] ?? null;

            if ($tls !== null && strcasecmp($tls->host, $host) === 0) {
                yield from $this->tlsFindings($site, $tls);
            }

            if ($http !== null && strcasecmp($http->host, $host) === 0) {
                yield from $this->headerFindings($site, $http);
                yield from $this->cookieFindings($site, $http);
            }
        }
    }

    /**
     * Per site id, its newest scan that connected (tls) and the newest whose
     * http checks worked too (http).
     *
     * @param  list<int>  $siteIds
     * @return array<int, array{tls?: SiteSecurityScan, http?: SiteSecurityScan}>
     */
    private function newestScans(array $siteIds): array
    {
        $newest = [];
        $scans = SiteSecurityScan::query()
            ->whereIn('monitored_system_id', $siteIds)
            ->whereNull('error')
            ->where('scanned_at', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->get();

        foreach ($scans as $scan) {
            $newest[$scan->monitored_system_id]['tls'] = $scan;

            if ($scan->headers_error === null && $scan->http_status !== null) {
                $newest[$scan->monitored_system_id]['http'] = $scan;
            }
        }

        return $newest;
    }

    /**
     * @return list<FindingData>
     */
    private function tlsFindings(MonitoredSystem $site, SiteSecurityScan $scan): array
    {
        $findings = [];

        if (in_array($scan->tls_protocol, self::OUTDATED_PROTOCOLS, true)) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'tls:protocol',
                severity: 'high',
                title: "The site supports nothing newer than {$this->protocolName($scan->tls_protocol)}",
                recommendation: 'Turn on TLS 1.2 and 1.3 in the web server or load balancer; browsers refuse older protocols.',
                details: ['protocol' => $scan->tls_protocol],
            );
        } elseif ($scan->legacy_protocols !== null && $scan->legacy_protocols !== []) {
            $legacy = array_map($this->protocolName(...), $scan->legacy_protocols);

            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'tls:legacy',
                severity: 'low',
                title: 'The site still accepts '.implode(' and ', $legacy),
                recommendation: 'Turn off TLS 1.0 and 1.1 once no client you care about needs them; TLS 1.2 and 1.3 are enough.',
                details: ['protocols' => $scan->legacy_protocols],
            );
        }

        if ($scan->chain_valid === false) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'tls:chain',
                severity: 'high',
                title: 'The certificate does not verify'.($scan->chain_error !== null ? ": {$scan->chain_error}" : ''),
                recommendation: "Install a certificate from a trusted authority that names the site's host, with its intermediate certificates.",
                details: ['error' => $scan->chain_error],
            );
        }

        $minKeyBits = self::MIN_KEY_BITS[$scan->key_type] ?? null;

        if ($minKeyBits !== null && $scan->key_bits !== null && $scan->key_bits < $minKeyBits) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'tls:key',
                severity: 'high',
                title: "The certificate has a weak {$scan->key_bits}-bit {$scan->key_type} key",
                recommendation: "Issue a new certificate with at least a {$minKeyBits}-bit {$scan->key_type} key.",
                details: ['key_type' => $scan->key_type, 'key_bits' => $scan->key_bits],
            );
        }

        if ($scan->cipher_bits !== null && $scan->cipher_bits < self::MIN_CIPHER_BITS) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'tls:cipher',
                severity: 'medium',
                title: "The site prefers a weak {$scan->cipher_bits}-bit cipher ({$scan->tls_cipher})",
                recommendation: 'Remove ciphers under 128 bits from the server configuration.',
                details: ['cipher' => $scan->tls_cipher, 'bits' => $scan->cipher_bits],
            );
        }

        return $findings;
    }

    /**
     * @return list<FindingData>
     */
    private function headerFindings(MonitoredSystem $site, SiteSecurityScan $scan): array
    {
        $findings = [];
        $headers = $scan->security_headers ?? [];
        $hsts = $headers['strict-transport-security'] ?? null;
        $maxAge = $hsts !== null && preg_match('/max-age\s*=\s*"?(\d+)/i', $hsts, $match) === 1 ? (int) $match[1] : 0;

        if ($maxAge === 0) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'headers:hsts',
                severity: 'medium',
                title: 'The site does not send Strict-Transport-Security',
                recommendation: 'Send "Strict-Transport-Security: max-age=31536000" so browsers only ever reach the site over https.',
                details: ['header' => $hsts],
            );
        } elseif ($maxAge < self::MIN_HSTS_SECONDS) {
            $days = intdiv($maxAge, self::SECONDS_PER_DAY);

            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'headers:hsts',
                severity: 'low',
                title: "Strict-Transport-Security lasts only {$days} ".($days === 1 ? 'day' : 'days'),
                recommendation: 'Raise its max-age to a year (31536000) once https works everywhere on the site.',
                details: ['header' => $hsts],
            );
        }

        $missing = array_values(array_diff_key(self::EXPECTED_HEADERS, $headers));
        $csp = $headers['content-security-policy'] ?? '';

        if (! isset($headers['x-frame-options']) && stripos($csp, 'frame-ancestors') === false) {
            $missing[] = 'X-Frame-Options (or a frame-ancestors policy)';
        }

        if ($missing !== []) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'headers:missing',
                severity: 'low',
                title: 'The site does not send '.$this->sentence($missing),
                recommendation: 'Add them in the web server or the app: they stop content sniffing, framing by other sites and injected scripts.',
                details: ['missing' => $missing],
            );
        }

        $leaks = $scan->version_leaks ?? [];

        if ($leaks !== []) {
            $named = collect($leaks)
                ->map(fn (string $value, string $name) => (self::HEADER_NAMES[$name] ?? $name).": {$value}")
                ->values()
                ->all();

            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'headers:version',
                severity: 'low',
                title: 'Response headers give away software versions ('.implode('; ', $named).')',
                recommendation: 'Hide versions in the web server and PHP (e.g. server_tokens off, ServerTokens Prod, expose_php = Off).',
                details: ['headers' => $leaks],
            );
        }

        if ($scan->https_redirect === false) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'http:redirect',
                severity: 'medium',
                title: 'Plain http does not redirect to https',
                recommendation: 'Redirect every http request to the same https URL with a 301.',
            );
        }

        return $findings;
    }

    /**
     * @return list<FindingData>
     */
    private function cookieFindings(MonitoredSystem $site, SiteSecurityScan $scan): array
    {
        $findings = [];
        $cookies = collect($scan->cookies ?? []);

        $notSecure = $cookies->reject(fn (array $cookie) => $cookie['secure'])->pluck('name')->unique()->values()->all();

        if ($notSecure !== []) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'cookies:secure',
                severity: 'medium',
                title: 'Cookies without the Secure flag: '.implode(', ', $notSecure),
                recommendation: 'Set Secure on every cookie (in Laravel, SESSION_SECURE_COOKIE=true) so they are never sent over plain http.',
                details: ['cookies' => $notSecure],
            );
        }

        $readable = $cookies
            ->reject(fn (array $cookie) => $cookie['httponly'])
            ->pluck('name')
            ->filter(fn (string $name) => preg_match(self::SESSION_COOKIE, $name) === 1 && preg_match(self::SCRIPT_COOKIE, $name) !== 1)
            ->unique()
            ->values()
            ->all();

        if ($readable !== []) {
            $findings[] = new FindingData(
                subject: $site,
                fingerprint: 'cookies:httponly',
                severity: 'low',
                title: 'Session cookies scripts can read (no HttpOnly): '.implode(', ', $readable),
                recommendation: 'Set HttpOnly on session and login cookies so an injected script cannot steal them.',
                details: ['cookies' => $readable],
            );
        }

        return $findings;
    }

    /**
     * @param  list<string>  $items
     */
    private function sentence(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' or '.$last;
    }

    /** OpenSSL's "TLSv1" and "TLSv1.1" as people say them. */
    private function protocolName(?string $protocol): string
    {
        return match ($protocol) {
            'TLSv1', 'TLSv1.0' => 'TLS 1.0',
            null => 'an unknown protocol',
            default => str_replace('v', ' ', $protocol),
        };
    }

    /** The host of a site's https URL, or null when the URL is not https. */
    private function httpsHost(MonitoredSystem $site): ?string
    {
        $url = (string) $site->url;
        $host = parse_url($url, PHP_URL_HOST);

        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' && is_string($host) && $host !== ''
            ? $host
            : null;
    }
}
