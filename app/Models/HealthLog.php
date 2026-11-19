<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'monitored_system_id',
        'cpu_usage',
        'ram_usage',
        'disk_usage',
        'status',
        'meta_data',
        'agent_snapshot_id',
    ];

    protected $casts = [
        'meta_data' => 'array',
        'cpu_usage' => 'float',
        'ram_usage' => 'float',
        'disk_usage' => 'float',
        'agent_snapshot_id' => 'integer',
    ];

    public function agentSnapshot(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystemAgentSnapshot::class, 'agent_snapshot_id');
    }

    /**
     * Get the monitored system that owns the health log.
     */
    public function monitoredSystem()
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
