<?php

declare(strict_types=1);

namespace App\Services\Security\Scan;

use RuntimeException;

/**
 * Connects to one https endpoint at an address the caller has already checked
 * is public (SNI and the expected name come from the host) and reports what it
 * negotiates: protocol, cipher, the certificate's key, whether the chain
 * verifies, and which legacy protocols it still accepts.
 *
 * Legacy protocols are tried with OpenSSL's security level lowered, so this
 * client can offer them at all; an endpoint the client still cannot reach
 * that way is reported as not accepting them.
 *
 * @phpstan-type TlsResult array{protocol: ?string, cipher: ?string, cipher_bits: ?int, key_type: ?string, key_bits: ?int, chain_valid: bool, chain_error: ?string, legacy_protocols: list<string>}
 */
class TlsProbe
{
    private const TIMEOUT_SECONDS = 10;

    private const MAX_ERROR_LENGTH = 255;

    /** Protocols no endpoint should still accept, by name. */
    private const LEGACY_PROTOCOLS = [
        'TLSv1.0' => STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT,
        'TLSv1.1' => STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT,
    ];

    /** What PHP reports as the negotiated protocol for each legacy protocol. */
    private const NEGOTIATED_NAMES = [
        'TLSv1.0' => 'TLSv1',
        'TLSv1.1' => 'TLSv1.1',
    ];

    /** Lets this client offer the legacy protocols and ciphers it refuses by default. */
    private const LEGACY_CIPHERS = 'DEFAULT@SECLEVEL=0';

    private const VERIFIED = ['verify_peer' => true, 'verify_peer_name' => true];

    private const UNVERIFIED = ['verify_peer' => false, 'verify_peer_name' => false];

    private const CHAIN_FAILED = 'certificate verify failed';

    private const KEY_TYPES = [
        OPENSSL_KEYTYPE_RSA => 'RSA',
        OPENSSL_KEYTYPE_DSA => 'DSA',
        OPENSSL_KEYTYPE_DH => 'DH',
        OPENSSL_KEYTYPE_EC => 'EC',
    ];

    /**
     * @return TlsResult
     *
     * @throws RuntimeException when no TLS connection can be made at all
     */
    public function probe(string $host, string $address, int $port): array
    {
        $client = false;
        $chainError = null;
        $failure = null;

        // At the default security level first, then lowered for an endpoint
        // that only speaks what this client refuses by default.
        foreach ([[], ['ciphers' => self::LEGACY_CIPHERS]] as $level) {
            [$client, $verifyError] = $this->connect($host, $address, $port, $level + self::VERIFIED);

            if ($client !== false) {
                break;
            }

            [$client, $error] = $this->connect($host, $address, $port, $level + self::UNVERIFIED);

            if ($client !== false) {
                $chainError = $verifyError ?? self::CHAIN_FAILED;

                break;
            }

            $failure ??= $error ?? $verifyError;
        }

        if ($client === false) {
            throw new RuntimeException($this->clean($failure ?? 'TLS connection failed'));
        }

        $crypto = stream_get_meta_data($client)['crypto'] ?? [];
        $certificate = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);

        [$keyType, $keyBits] = $this->key($certificate);

        return [
            'protocol' => is_string($crypto['protocol'] ?? null) ? $crypto['protocol'] : null,
            'cipher' => is_string($crypto['cipher_name'] ?? null) ? $crypto['cipher_name'] : null,
            'cipher_bits' => is_int($crypto['cipher_bits'] ?? null) ? $crypto['cipher_bits'] : null,
            'key_type' => $keyType,
            'key_bits' => $keyBits,
            'chain_valid' => $chainError === null,
            'chain_error' => $chainError === null ? null : $this->clean($chainError),
            'legacy_protocols' => $this->legacyProtocols($host, $address, $port),
        ];
    }

    /**
     * @return list<string> the legacy protocols the endpoint accepted
     */
    private function legacyProtocols(string $host, string $address, int $port): array
    {
        $accepted = [];

        foreach (self::LEGACY_PROTOCOLS as $name => $method) {
            [$client] = $this->connect($host, $address, $port, self::UNVERIFIED + [
                'crypto_method' => $method,
                'ciphers' => self::LEGACY_CIPHERS,
            ]);

            if ($client === false) {
                continue;
            }

            $negotiated = stream_get_meta_data($client)['crypto']['protocol'] ?? null;
            fclose($client);

            if ($negotiated === self::NEGOTIATED_NAMES[$name]) {
                $accepted[] = $name;
            }
        }

        return $accepted;
    }

    /**
     * @param  array<string, mixed>  $options  ssl context options
     * @return array{0: resource|false, 1: ?string} the client, or false and why
     */
    private function connect(string $host, string $address, int $port, array $options): array
    {
        $context = stream_context_create(['ssl' => $options + [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'capture_peer_cert' => true,
        ]]);

        $target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$address}]" : $address;
        $warning = null;

        set_error_handler(function (int $level, string $message) use (&$warning): bool {
            $warning ??= $message;

            return true;
        });

        try {
            $client = stream_socket_client(
                'ssl://'.$target.':'.$port,
                $errorCode,
                $errorMessage,
                self::TIMEOUT_SECONDS,
                STREAM_CLIENT_CONNECT,
                $context,
            );
        } finally {
            restore_error_handler();
        }

        if ($client === false) {
            return [false, $warning ?? ($errorMessage !== '' ? $errorMessage : null)];
        }

        return [$client, null];
    }

    /**
     * @return array{0: ?string, 1: ?int} the key's type and size in bits
     */
    private function key(mixed $certificate): array
    {
        if ($certificate === null) {
            return [null, null];
        }

        $key = @openssl_pkey_get_public($certificate);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($details === false) {
            return [null, null];
        }

        return [self::KEY_TYPES[$details['type']] ?? null, is_int($details['bits'] ?? null) ? $details['bits'] : null];
    }

    /**
     * PHP wraps OpenSSL's reason in boilerplate ("SSL operation failed with
     * code 1. OpenSSL Error messages: error:0A000086:SSL routines::certificate
     * verify failed"): keep the reason, cut to fit.
     */
    private function clean(string $message): string
    {
        $message = (string) preg_replace('/^stream_socket_client\(\): /', '', $message);

        if (preg_match('/error:[0-9A-F]+:[^:]*::([^\n]+)\s*$/', $message, $match) === 1) {
            $message = $match[1];
        }

        return mb_substr(trim($message), 0, self::MAX_ERROR_LENGTH);
    }
}
