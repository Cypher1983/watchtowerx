<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MonitoredSystemPackageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Composer package version a system's BeaconX agent reported. Rows are
 * history: a version no longer installed gets removed_at and stays.
 */
class MonitoredSystemPackage extends Model
{
    /** @use HasFactory<MonitoredSystemPackageFactory> */
    use HasFactory;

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
