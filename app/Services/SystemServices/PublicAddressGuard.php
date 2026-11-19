<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

/**
 * Decides whether a URL may be fetched by the server (SSRF protection): its host
 * must resolve, and every address it resolves to (IPv4 and IPv6) must be public.
 * Call it again right before each request — DNS can change after validation.
 */
class PublicAddressGuard
{
    private const PUBLIC_ONLY = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;

    public function isPublicUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $this->isPublicHost($host);
    }

    /**
     * Same check for a bare host name or IP (e.g. an IMAP server).
     */
    public function isPublicHost(string $host): bool
    {
        $host = trim($host, '[] ');

        if ($host === '') {
            return false;
        }

        $addresses = $this->resolve($host);

        if ($addresses === []) {
            return false; // unresolvable: fail closed
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, self::PUBLIC_ONLY) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        $addresses = [];
        foreach ($records as $record) {
            if (isset($record['ip'])) {
                $addresses[] = $record['ip'];
            }
            if (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return $addresses;
    }
}
