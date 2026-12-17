<?php

declare(strict_types=1);

namespace App\Services\Security\Scan;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Asks a site's https URL for its response headers, and plain http for its
 * redirect, at an address the caller has already checked is public: curl is
 * pinned to that address, and no redirect is followed, so a request never
 * reaches another host. Certificates are not verified here; the TLS probe
 * reports on them.
 *
 * @phpstan-type Cookie array{name: string, secure: bool, httponly: bool, samesite: ?string}
 * @phpstan-type HeaderResult array{http_status: int, security_headers: array<string, string>, version_leaks: array<string, string>, cookies: list<Cookie>, https_redirect: ?bool}
 */
class HeaderProbe
{
    private const TIMEOUT_SECONDS = 10;

    private const HTTP_PORT = 80;

    private const MAX_VALUE_LENGTH = 255;

    private const USER_AGENT = 'WatchTowerX security scan';

    /** "name/1", "name/v1" or a dotted "1.2" standing on its own. */
    private const VERSION_PATTERN = '~/v?\d|(^|[\s(])v?\d+\.\d+~';

    /** Headers that harden a site, by their lower-case name. */
    public const SECURITY_HEADERS = [
        'strict-transport-security',
        'content-security-policy',
        'x-content-type-options',
        'x-frame-options',
        'referrer-policy',
        'permissions-policy',
    ];

    /** Headers that may name the software and its version. */
    public const VERSION_HEADERS = [
        'server',
        'x-powered-by',
        'x-aspnet-version',
        'x-aspnetmvc-version',
        'x-generator',
    ];

    /**
     * @return HeaderResult
     *
     * @throws ConnectionException when the https URL does not answer
     */
    public function probe(string $url, string $host, string $address, int $port): array
    {
        $response = $this->request($host, $address, $port)->get($url);
        $psr = $response->toPsrResponse();

        $securityHeaders = [];

        foreach (self::SECURITY_HEADERS as $name) {
            if ($psr->hasHeader($name)) {
                $securityHeaders[$name] = $this->cut($psr->getHeaderLine($name));
            }
        }

        $versionLeaks = [];

        foreach (self::VERSION_HEADERS as $name) {
            $value = $psr->getHeaderLine($name);

            // "nginx" names the server; "nginx/1.18.0" or "4.0.30319" give away
            // a version. A node name such as "BunnyCDN-JH1-1032" does not.
            if (preg_match(self::VERSION_PATTERN, $value) === 1) {
                $versionLeaks[$name] = $this->cut($value);
            }
        }

        return [
            'http_status' => $response->status(),
            'security_headers' => $securityHeaders,
            'version_leaks' => $versionLeaks,
            'cookies' => array_map($this->cookie(...), $psr->getHeader('Set-Cookie')),
            'https_redirect' => $this->httpsRedirect($url, $host, $address),
        ];
    }

    /**
     * Whether plain http on port 80 sends visitors to https: true for a
     * redirect to https, false for anything else it answers, null when it does
     * not answer (no plain http at all, which is fine).
     */
    private function httpsRedirect(string $url, string $host, string $address): ?bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        $query = parse_url($url, PHP_URL_QUERY);
        $httpUrl = 'http://'.$host.($path === '' ? '/' : $path).(is_string($query) ? '?'.$query : '');

        try {
            $response = $this->request($host, $address, self::HTTP_PORT)->get($httpUrl);
        } catch (ConnectionException) {
            return null;
        }

        return $response->redirect()
            && str_starts_with(strtolower($response->header('Location')), 'https://');
    }

    private function request(string $host, string $address, int $port): PendingRequest
    {
        $pinned = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$address}]" : $address;

        return Http::timeout(self::TIMEOUT_SECONDS)
            ->withoutVerifying()
            ->withoutRedirecting()
            ->withUserAgent(self::USER_AGENT)
            ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinned}"]]]);
    }

    /**
     * "session=abc; Path=/; Secure; HttpOnly; SameSite=Lax" → its name and flags.
     *
     * @return Cookie
     */
    private function cookie(string $header): array
    {
        $parts = array_map('trim', explode(';', $header));
        $name = $this->cut(trim(explode('=', (string) array_shift($parts), 2)[0]));
        $flags = ['secure' => false, 'httponly' => false, 'samesite' => null];

        foreach ($parts as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            $key = strtolower(trim((string) $key));

            match ($key) {
                'secure' => $flags['secure'] = true,
                'httponly' => $flags['httponly'] = true,
                'samesite' => $flags['samesite'] = ucfirst(strtolower(trim((string) $value))),
                default => null,
            };
        }

        return ['name' => $name] + $flags;
    }

    private function cut(string $value): string
    {
        return mb_substr($value, 0, self::MAX_VALUE_LENGTH);
    }
}
