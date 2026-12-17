<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A production npm package version a system's BeaconX agent reported (BeaconX
 * 9.4+). Rows are history: a version no longer installed gets removed_at and
 * stays.
 *
 * @property int $id
 * @property int $monitored_system_id
 * @property string $name
 * @property string $version
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $removed_at
 */
class MonitoredSystemNpmPackage extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'name',
        'version',
        'first_seen_at',
        'last_seen_at',
        'removed_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'removed_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    /**
     * The versions installed now.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInstalled(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }
}
