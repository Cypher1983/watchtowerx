<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a site's https endpoint negotiated at one daily security scan. A scan
 * that could not connect keeps only its error. Rows are history.
 *
 * @property list<string>|null $legacy_protocols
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
        'error',
    ];

    protected $casts = [
        'monitored_system_id' => 'integer',
        'scanned_at' => 'datetime',
        'cipher_bits' => 'integer',
        'key_bits' => 'integer',
        'chain_valid' => 'boolean',
        'legacy_protocols' => 'array',
    ];

    /**
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
