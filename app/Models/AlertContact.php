<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AlertContact extends Model
{
    protected $fillable = ['name', 'email', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function monitoredSystems(): BelongsToMany
    {
        return $this->belongsToMany(MonitoredSystem::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeGlobal($query)
    {
        return $query->doesntHave('monitoredSystems');
    }

    public function scopeForSystem($query, int $systemId)
    {
        return $query->whereHas('monitoredSystems', fn ($q) => $q->where('monitored_systems.id', $systemId));
    }
}
