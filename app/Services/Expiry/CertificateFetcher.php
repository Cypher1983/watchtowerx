<?php

declare(strict_types=1);

namespace App\Services\Expiry;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Reads the TLS certificate a host serves, connecting to an address the caller
 * has already checked is public (SNI and the expected name come from the host).
 * The chain is not verified: an expired or self-signed certificate still has a
 * date worth reporting.
 */
class CertificateFetcher
{
    private const PORT = 443;

    private const TIMEOUT_SECONDS = 10;

    /**
     * @return array{expires_at: Carbon, issuer: string|null}
     *
     * @throws RuntimeException when the certificate cannot be read
     */
    public function fetch(string $host, string $address): array
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
        ]]);

        $target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$address}]" : $address;

        $client = @stream_socket_client(
            'ssl://'.$target.':'.self::PORT,
            $errorCode,
            $errorMessage,
            self::TIMEOUT_SECONDS,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($client === false) {
            throw new RuntimeException($errorMessage !== '' ? $errorMessage : 'TLS connection failed');
        }

        $certificate = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);

        $parsed = $certificate ? openssl_x509_parse($certificate) : false;

        if (! is_array($parsed) || ! isset($parsed['validTo_time_t'])) {
            throw new RuntimeException('No certificate was presented');
        }

        $issuer = $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? null;

        return [
            'expires_at' => Carbon::createFromTimestamp((int) $parsed['validTo_time_t']),
            'issuer' => is_string($issuer) ? $issuer : null,
        ];
    }
}
