<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A recurring maintenance window of one system: on the listed weekdays
 * (0 = Sunday), from starts_at ("HH:MM:SS" in the app timezone) for
 * duration_minutes.
 *
 * @property list<int> $days
 */
class MaintenanceSchedule extends Model
{
    use Audited;
    use SoftDeletes;

    protected $fillable = [
        'monitored_system_id',
        'days',
        'starts_at',
        'duration_minutes',
        'suppress_status_flips',
        'is_active',
        'note',
    ];

    protected $casts = [
        'monitored_system_id' => 'integer',
        'days' => 'array',
        'starts_at' => 'string',
        'duration_minutes' => 'integer',
        'suppress_status_flips' => 'boolean',
        'is_active' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function system(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class, 'monitored_system_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
