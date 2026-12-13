<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AlertContact extends Model
{
    use Audited;

    protected $fillable = ['name', 'email', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** @return BelongsToMany<MonitoredSystem, $this> */
    public function monitoredSystems(): BelongsToMany
    {
        return $this->belongsToMany(MonitoredSystem::class);
    }

    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeGlobal($query): Builder
    {
        return $query->doesntHave('monitoredSystems');
    }

    public function scopeForSystem($query, int $systemId): Builder
    {
        return $query->whereHas('monitoredSystems', fn ($q) => $q->where('monitored_systems.id', $systemId));
    }
}
