<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoredSystemActiveLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'system_id',
        'changed_at',
        'is_active',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /**
     * Get the changed_at timestamp in application timezone
     */
    public function getChangedAtFormattedAttribute(): string
    {
        return $this->changed_at ? 
            \App\Services\SystemServices\TimezoneService::formatForDisplay($this->changed_at) : '';
    }

    /**
     * Get the monitored system that this log belongs to
     *
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class, 'system_id');
    }

    /**
     * Scope to get logs for a specific monitored system
     */
    public function scopeForSystem($query, $systemId): Builder
    {
        return $query->where('system_id', $systemId);
    }

    /**
     * Scope to get active state changes
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get inactive state changes
     */
    public function scopeInactive($query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * Scope to get logs within a date range
     */
    public function scopeWithinDateRange($query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('changed_at', [$startDate, $endDate]);
    }

    /**
     * Scope to order by most recent changes first
     */
    public function scopeLatest($query): Builder
    {
        return $query->orderBy('changed_at', 'desc');
    }

    /**
     * Get a human-readable status description
     */
    public function getStatusDescriptionAttribute(): string
    {
        return $this->is_active ? 'Activated' : 'Deactivated';
    }
}