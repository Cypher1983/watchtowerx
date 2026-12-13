<?php

declare(strict_types=1);

namespace App\Services\Expiry;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Looks up when a domain's registration expires through RDAP, the JSON successor
 * of WHOIS. rdap.org redirects to the registry that holds the domain; the host is
 * fixed, so no user-supplied URL is fetched.
 */
class DomainExpiryFetcher
{
    private const RDAP_URL = 'https://rdap.org/domain/';

    private const TIMEOUT_SECONDS = 15;

    /** Second-level labels under which registrations sit one level deeper (example.co.za). */
    private const SECOND_LEVEL_LABELS = ['ac', 'co', 'com', 'edu', 'gov', 'net', 'org'];

    private const COUNTRY_CODE_LENGTH = 2;

    /**
     * The registered domain of a host name, e.g. shop.example.co.za → example.co.za;
     * null for an IP address or a single label.
     */
    public function registeredDomain(string $host): ?string
    {
        $host = strtolower(rtrim(trim($host), '.'));

        if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            return null;
        }

        $labels = explode('.', $host);
        $count = count($labels);

        if ($count < 2) {
            return null;
        }

        $deeper = $count >= 3
            && strlen($labels[$count - 1]) === self::COUNTRY_CODE_LENGTH
            && in_array($labels[$count - 2], self::SECOND_LEVEL_LABELS, true);

        return implode('.', array_slice($labels, $deeper ? -3 : -2));
    }

    /**
     * @throws RuntimeException when the registry gives no expiry date
     */
    public function fetch(string $domain): Carbon
    {
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->accept('application/rdap+json')
                ->get(self::RDAP_URL.rawurlencode($domain));
        } catch (Throwable $e) {
            throw new RuntimeException('RDAP lookup failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException("RDAP lookup failed (HTTP {$response->status()})");
        }

        foreach ((array) $response->json('events', []) as $event) {
            if (is_array($event) && ($event['eventAction'] ?? null) === 'expiration' && is_string($event['eventDate'] ?? null)) {
                try {
                    return Carbon::parse($event['eventDate']);
                } catch (Throwable) {
                    break;
                }
            }
        }

        throw new RuntimeException('The registry gives no expiry date');
    }
}
