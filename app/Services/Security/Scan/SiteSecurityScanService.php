<?php

declare(strict_types=1);

namespace App\Services\Security\Scan;

use App\Models\MonitoredSystem;
use App\Models\SiteSecurityScan;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

/**
 * Scans the https endpoint of every active site once a day (TLS first, then
 * its response headers and plain http redirect) and keeps what it found as a
 * site_security_scans row, connecting only to an address the guard
 * resolves to a public one right before the scan. A scan that cannot connect
 * is kept with its error, so a site that stopped answering shows as such.
 */
class SiteSecurityScanService
{
    private const HTTPS_PORT = 443;

    private const NOT_PUBLIC = 'The host does not resolve to a public address';

    private const MAX_ERROR_LENGTH = 255;

    public function __construct(
        private readonly TlsProbe $probe,
        private readonly HeaderProbe $headers,
        private readonly PublicAddressGuard $addressGuard,
    ) {}

    /**
     * @return array{sites: int, failed: int}
     */
    public function scanAll(): array
    {
        $totals = ['sites' => 0, 'failed' => 0];

        MonitoredSystem::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->each(function (MonitoredSystem $site) use (&$totals): void {
                $scan = $this->scan($site);

                if ($scan === null) {
                    return;
                }

                $totals['sites']++;

                if ($scan->error !== null) {
                    $totals['failed']++;
                }
            });

        return $totals;
    }

    /**
     * Scans one site, or returns null when its URL is not https.
     */
    public function scan(MonitoredSystem $site): ?SiteSecurityScan
    {
        $url = (string) $site->url;
        $host = parse_url($url, PHP_URL_HOST);

        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' || ! is_string($host) || $host === '') {
            return null;
        }

        $port = parse_url($url, PHP_URL_PORT);
        $port = is_int($port) ? $port : self::HTTPS_PORT;
        $addresses = $this->addressGuard->publicAddressesOfUrl($url);
        $attributes = ['monitored_system_id' => $site->id, 'scanned_at' => now(), 'host' => $host];

        if ($addresses === []) {
            return SiteSecurityScan::create($attributes + ['error' => self::NOT_PUBLIC]);
        }

        try {
            $result = $this->probe->probe($host, $addresses[0], $port);
        } catch (RuntimeException $e) {
            return SiteSecurityScan::create($attributes + ['address' => $addresses[0], 'error' => $e->getMessage()]);
        }

        return SiteSecurityScan::create($attributes + $this->httpChecks($url, $host, $addresses[0], $port) + [
            'address' => $addresses[0],
            'tls_protocol' => $result['protocol'],
            'tls_cipher' => $result['cipher'],
            'cipher_bits' => $result['cipher_bits'],
            'key_type' => $result['key_type'],
            'key_bits' => $result['key_bits'],
            'chain_valid' => $result['chain_valid'],
            'chain_error' => $result['chain_error'],
            'legacy_protocols' => $result['legacy_protocols'],
        ]);
    }

    /**
     * The http columns of a scan whose TLS connection worked; a failure is kept
     * in headers_error without losing the TLS results.
     *
     * @return array<string, mixed>
     */
    private function httpChecks(string $url, string $host, string $address, int $port): array
    {
        try {
            return $this->headers->probe($url, $host, $address, $port);
        } catch (ConnectionException $e) {
            return ['headers_error' => mb_substr($e->getMessage(), 0, self::MAX_ERROR_LENGTH)];
        }
    }
}
