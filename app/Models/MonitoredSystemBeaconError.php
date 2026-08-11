<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoredSystemBeaconError extends Model
{
    use HasFactory;

    protected $fillable = [
        'monitored_system_id',
        'type',
        'message',
        'payload',
        'consecutive_failures',
        'occurred_at',
        'resolved_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'consecutive_failures' => 'integer',
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
