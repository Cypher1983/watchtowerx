<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Error extends Model
{
    use HasFactory;

    // Specify the table name (optional if it follows Laravel convention)
    protected $table = 'errors';

    // Specify which fields are mass assignable
    protected $fillable = [
        'system_id',
        'error_code',
        'error_type',
        'error_message',
        'occurred_at',
        'created_at',
        'updated_at'
    ];


    protected $dates = ['occurred_at'];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /**
     * Get the occurred_at timestamp in application timezone
     */
    public function getOccurredAtFormattedAttribute(): string
    {
        return $this->occurred_at ? 
            \App\Services\SystemServices\TimezoneService::formatForDisplay($this->occurred_at) : '';
    }

    /**
     * Get the monitored system that this error belongs to
     *
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class, 'system_id');
    }

    /**
     * Scope to get errors for a specific system
     */
    public function scopeForSystem($query, $systemId): Builder
    {
        return $query->where('system_id', $systemId);
    }

    /**
     * Scope to get recent errors
     */
    public function scopeRecent($query, $days = 7): Builder
    {
        return $query->where('occurred_at', '>=', now()->subDays($days));
    }

    /**
     * Scope to get errors by type
     */
    public function scopeByType($query, $type): Builder
    {
        return $query->where('error_type', $type);
    }
}
