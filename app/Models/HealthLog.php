<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\MonitoredSystemServices\AgentSnapshotService;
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

    /** @return BelongsTo<MonitoredSystemAgentSnapshot, $this> */
    public function agentSnapshot(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystemAgentSnapshot::class, 'agent_snapshot_id');
    }

    /**
     * The payload as the agent reported it: the stored metrics plus the agent
     * facts kept in the linked snapshot. meta_data alone lacks those facts
     * (runtime, drivers, file permissions…) on slimmed rows. Eager-load
     * agentSnapshot when reading many rows.
     *
     * @return array<string, mixed>
     */
    public function fullMetaData(): array
    {
        return app(AgentSnapshotService::class)->restore($this->meta_data ?? [], $this->agentSnapshot);
    }

    /**
     * Get the monitored system that owns the health log.
     *
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
