<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertContact extends Model
{
    protected $fillable = ['name', 'email', 'monitored_system_id', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeGlobal($query)
    {
        return $query->whereNull('monitored_system_id');
    }

    public function scopeForSystem($query, int $systemId)
    {
        return $query->where('monitored_system_id', $systemId);
    }
}
