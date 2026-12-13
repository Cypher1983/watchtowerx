<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Environment;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A server that monitored systems are hosted on.
 */
class Server extends Model
{
    use Audited;
    use HasFactory, SoftDeletes;

    /** A report older than this no longer describes the server now. */
    public const METRICS_STALE_AFTER_MINUTES = 15;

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
     * The alerts of the systems on this server.
     *
     * @return HasManyThrough<Alert, MonitoredSystem, $this>
     */
    public function alerts(): HasManyThrough
    {
        return $this->hasManyThrough(Alert::class, MonitoredSystem::class, 'server_id', 'system_id');
    }

    /**
     * The cron jobs the systems on this server report.
     *
     * @return HasManyThrough<MonitoredSystemCronJob, MonitoredSystem, $this>
     */
    public function cronJobs(): HasManyThrough
    {
        return $this->hasManyThrough(MonitoredSystemCronJob::class, MonitoredSystem::class);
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

    /**
     * Servers in one environment, or every server for null ("all").
     *
     * @param  Builder<Server>  $query
     * @return Builder<Server>
     */
    public function scopeInEnvironment(Builder $query, ?Environment $environment): Builder
    {
        return $environment === null ? $query : $query->where('env_type', $environment->value);
    }

    /**
     * CPU, RAM and disk from the newest BeaconX report of any of this server's
     * sites, or null when none has reported. Expects monitoredSystems.latestHealthLog
     * to be loaded (so a list of servers costs a fixed number of queries).
     *
     * @return array{cpu: ?float, ram: ?float, disk: ?float, reported_at: string, stale: bool}|null
     */
    public function latestReportedMetrics(): ?array
    {
        $latest = $this->monitoredSystems
            ->map(fn (MonitoredSystem $site) => $site->latestHealthLog)
            ->filter()
            ->sortByDesc(fn (HealthLog $log) => $log->created_at)
            ->first();

        if ($latest === null) {
            return null;
        }

        return [
            'cpu' => $latest->cpu_usage,
            'ram' => $latest->ram_usage,
            'disk' => $latest->disk_usage,
            'reported_at' => $latest->created_at->toIso8601String(),
            'stale' => $latest->created_at->lessThan(now()->subMinutes(self::METRICS_STALE_AFTER_MINUTES)),
        ];
    }
}
