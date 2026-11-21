<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A server that monitored systems are hosted on.
 */
class Server extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'hostname',
        'ip_addresses',
        'env_type',
        'is_active',
        'notes',
        'isp_id',
        'location',
        'plan_reference',
        'monthly_cost',
        'cpu_cores',
        'ram_gb',
        'disk_gb',
        'os',
        'os_version',
        'web_server',
        'php_version',
        'database',
        'tech_notes',
        'owner',
        'owner_contact',
        'purchased_at',
        'renewal_at',
        'end_of_life_at',
    ];

    protected $casts = [
        'ip_addresses' => 'array',
        'is_active' => 'boolean',
        'monthly_cost' => 'decimal:2',
        'cpu_cores' => 'integer',
        'ram_gb' => 'integer',
        'disk_gb' => 'integer',
        'purchased_at' => 'date',
        'renewal_at' => 'date',
        'end_of_life_at' => 'date',
        'deleted_at' => 'datetime',
    ];

    /** @return HasMany<MonitoredSystem, $this> */
    public function monitoredSystems(): HasMany
    {
        return $this->hasMany(MonitoredSystem::class);
    }

    /**
     * The hosting provider.
     *
     * @return BelongsTo<Isp, $this>
     */
    public function isp(): BelongsTo
    {
        return $this->belongsTo(Isp::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
