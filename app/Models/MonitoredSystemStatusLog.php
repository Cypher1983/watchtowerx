<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\SystemServices\TimezoneService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoredSystemStatusLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'monitored_system_id',
        'status',
        'checked_at',
        'response_time',
        'status_code',
        'source',
    ];

    protected $casts = [
        'checked_at' => 'datetime',
    ];

    /**
     * Get the checked_at timestamp in application timezone
     */
    public function getCheckedAtFormattedAttribute(): string
    {
        return $this->checked_at ?
            TimezoneService::formatForDisplay($this->checked_at) : '';
    }

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
