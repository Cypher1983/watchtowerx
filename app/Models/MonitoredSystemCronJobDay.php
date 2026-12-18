<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A frequent cron job's successful runs on one day (app timezone), counted
 * instead of kept one by one. Its failures are runs of their own.
 */
class MonitoredSystemCronJobDay extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'job_name',
        'date',
        'successes',
        'total_duration_ms',
        'shortest_ms',
        'longest_ms',
    ];

    protected $casts = [
        'date' => 'date',
        'successes' => 'integer',
        'total_duration_ms' => 'integer',
        'shortest_ms' => 'integer',
        'longest_ms' => 'integer',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
