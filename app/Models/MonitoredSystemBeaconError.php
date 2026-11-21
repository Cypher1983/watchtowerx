<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoredSystemBeaconError extends Model
{
    use HasFactory;

    /**
     * A silence is only a confirmed outage once this many consecutive heartbeat
     * checks found the beacon silent; a single late beacon must not flip the
     * system Down (mirrors the two-strike rule for HTTP checks).
     */
    public const CONFIRMED_AFTER_MISSES = 2;

    protected $fillable = [
        'monitored_system_id',
        'type',
        'message',
        'payload',
        'consecutive_failures',
        'occurred_at',
        'resolved_at',
        'last_alert_sent_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'consecutive_failures' => 'integer',
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
        'last_alert_sent_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    /** Silences that reached the miss threshold, i.e. real outages. */
    public function scopeConfirmedSilences(Builder $query): Builder
    {
        return $query->where('type', 'silence')
            ->where('consecutive_failures', '>=', self::CONFIRMED_AFTER_MISSES);
    }

    public function isConfirmedSilence(): bool
    {
        return $this->type === 'silence'
            && (int) $this->consecutive_failures >= self::CONFIRMED_AFTER_MISSES;
    }
}
