<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a site's https endpoint negotiated and answered at one daily security
 * scan. A scan that could not connect keeps only its error; one whose TLS
 * worked but whose http checks failed keeps headers_error. Rows are history.
 *
 * @property list<string>|null $legacy_protocols
 * @property array<string, string>|null $security_headers
 * @property array<string, string>|null $version_leaks
 * @property list<array{name: string, secure: bool, httponly: bool, samesite: ?string}>|null $cookies
 */
class SiteSecurityScan extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'scanned_at',
        'host',
        'address',
        'tls_protocol',
        'tls_cipher',
        'cipher_bits',
        'key_type',
        'key_bits',
        'chain_valid',
        'chain_error',
        'legacy_protocols',
        'http_status',
        'security_headers',
        'version_leaks',
        'cookies',
        'https_redirect',
        'headers_error',
        'error',
    ];

    protected $casts = [
        'monitored_system_id' => 'integer',
        'scanned_at' => 'datetime',
        'cipher_bits' => 'integer',
        'key_bits' => 'integer',
        'chain_valid' => 'boolean',
        'legacy_protocols' => 'array',
        'http_status' => 'integer',
        'security_headers' => 'array',
        'version_leaks' => 'array',
        'cookies' => 'array',
        'https_redirect' => 'boolean',
    ];

    /**
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
