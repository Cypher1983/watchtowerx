<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One distinct set of slow-changing BeaconX agent facts for a system, shared by
 * every health log that reported it.
 */
class MonitoredSystemAgentSnapshot extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'hash',
        'facts',
        'first_seen_at',
        'last_seen_at',
    ];

    protected $casts = [
        'facts' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
