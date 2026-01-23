<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
    ];

    protected $casts = [
        'meta_data' => 'array',
        'cpu_usage' => 'float',
        'ram_usage' => 'float',
        'disk_usage' => 'float',
    ];

    /**
     * Get the monitored system that owns the health log.
     */
    public function monitoredSystem()
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
