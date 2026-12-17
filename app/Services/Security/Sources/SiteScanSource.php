<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Models\SiteSecurityScan;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * What the daily security:scan found on each active https site, from its
 * newest scan that connected. A scan that failed leaves the findings of the
 * last good one in place rather than resolving them, and a site whose URL
 * changed host waits for a scan of the new one.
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
            $scan = $scans[$site->id] ?? null;

            if ($scan === null || strcasecmp($scan->host, (string) $this->httpsHost($site)) !== 0) {
                continue;
            }

            yield from $this->tlsFindings($site, $scan);
        }
    }

    /**
     * @param  list<int>  $siteIds
     * @return array<int, SiteSecurityScan> site id => its newest scan that connected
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
            $newest[$scan->monitored_system_id] = $scan;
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
