<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Environment;
use App\Models\Concerns\Audited;
use App\Services\MonitoredSystemServices\UptimeCalculatorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class MonitoredSystem extends Model
{
    use Audited;
    use HasFactory, SoftDeletes;

    /** Used when neither the system nor the global config sets a beacon silence threshold. */
    public const DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES = 5;

    private const BEACON_INTERVAL_SAMPLE_SIZE = 50;

    private const API_TOKEN_HINT_LENGTH = 8;

    protected $appends = ['is_beacon_only', 'down_sources', 'beacon_pending'];

    /**
     * The beacon token authenticates writes for this system; it must not ride along
     * in every serialized listing. Pages that need it pass it explicitly.
     */
    protected $hidden = ['api_token'];

    protected $fillable = [
        'reported_hostname',
        'composer_content_hash',
        'packages_reported_at',
        'npm_content_hash',
        'npm_packages_reported_at',
        'name',
        'url',
        'resolved_ip',
        'type',
        'status',
        'uptime_30d',
        'notes',
        'last_error',
        'is_active',
        'is_online',
        'last_checked_at',
        'last_downtime_at',
        'outage_acknowledged_at',
        'outage_acknowledged_by',
        'consecutive_failures',
        'response_times',
        'isp_id',
        'isp_cc_emails',
        'server_id',
        'env_type',
        'last_alert_sent_at',
        'enable_cron_monitoring',
        'http_checks_enabled',
        'enable_beaconx_monitoring',
        'beacon_alerts_enabled',
        'verify_ssl',
        'api_token',
        'last_beacon_at',
        'resource_alert_thresholds',
        'db_type',
        'telegram_config_id',
        'maintenance_starts_at',
        'maintenance_ends_at',
        'maintenance_suppress_alerts',
        'maintenance_suppress_status_flips',
        'beacon_silence_threshold_minutes',
        'http_online',
        'beacon_online',
        'resolv_application_slug',
        'github_repository_id',
        'ssl_expires_at',
        'ssl_issuer',
        'ssl_error',
        'ssl_checked_at',
        'ssl_alerted_days',
        'domain_expires_at',
        'domain_error',
        'domain_checked_at',
        'domain_alerted_days',
        'escalated_at',
    ];

    protected $casts = [
        'github_repository_id' => 'integer',
        'is_active' => 'boolean',
        'is_online' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_downtime_at' => 'datetime',
        'outage_acknowledged_at' => 'datetime',
        'outage_acknowledged_by' => 'integer',
        'last_alert_sent_at' => 'datetime',
        'response_times' => 'array',
        'uptime_30d' => 'decimal:2',
        'deleted_at' => 'datetime',
        'enable_cron_monitoring' => 'boolean',
        'http_checks_enabled' => 'boolean',
        'enable_beaconx_monitoring' => 'boolean',
        'beacon_alerts_enabled' => 'boolean',
        'verify_ssl' => 'boolean',
        'last_beacon_at' => 'datetime',
        'resource_alert_thresholds' => 'array',
        'isp_cc_emails' => 'array',
        'maintenance_starts_at' => 'datetime',
        'maintenance_ends_at' => 'datetime',
        'maintenance_suppress_alerts' => 'boolean',
        'maintenance_suppress_status_flips' => 'boolean',
        'beacon_silence_threshold_minutes' => 'integer',
        'http_online' => 'boolean',
        'beacon_online' => 'boolean',
        'packages_reported_at' => 'datetime',
        'npm_packages_reported_at' => 'datetime',
        'ssl_expires_at' => 'datetime',
        'ssl_checked_at' => 'datetime',
        'ssl_alerted_days' => 'integer',
        'domain_expires_at' => 'datetime',
        'domain_checked_at' => 'datetime',
        'domain_alerted_days' => 'integer',
        'escalated_at' => 'datetime',
    ];

    /**
     * The monitor's own state, not changes anyone made: left out of the audit log.
     *
     * @return list<string>
     */
    public function auditIgnored(): array
    {
        return [
            'status', 'is_online', 'http_online', 'beacon_online', 'uptime_30d', 'last_error',
            'last_checked_at', 'last_downtime_at', 'last_alert_sent_at', 'last_beacon_at',
            'consecutive_failures', 'response_times', 'resolved_ip', 'reported_hostname',
            'composer_content_hash', 'packages_reported_at', 'npm_content_hash', 'npm_packages_reported_at', 'escalated_at',
            'ssl_expires_at', 'ssl_issuer', 'ssl_error', 'ssl_checked_at', 'ssl_alerted_days',
            'domain_expires_at', 'domain_error', 'domain_checked_at', 'domain_alerted_days',
        ];
    }

    /**
     * Daily security scans of the site's https endpoint, newest last.
     *
     * @return HasMany<SiteSecurityScan, $this>
     */
    public function securityScans(): HasMany
    {
        return $this->hasMany(SiteSecurityScan::class);
    }

    /** @return HasMany<MaintenanceSchedule, $this> */
    public function maintenanceSchedules(): HasMany
    {
        return $this->hasMany(MaintenanceSchedule::class, 'monitored_system_id');
    }

    /** @return HasMany<Alert, $this> */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class, 'system_id');
    }

    /** @return HasMany<MonitoredSystemStatusLog, $this> */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(MonitoredSystemStatusLog::class, 'monitored_system_id');
    }

    /** @return HasMany<MonitoredSystemActiveLog, $this> */
    public function activeLogs(): HasMany
    {
        return $this->hasMany(MonitoredSystemActiveLog::class, 'system_id');
    }

    /** @return HasMany<Error, $this> */
    public function errors(): HasMany
    {
        return $this->hasMany(Error::class, 'system_id');
    }

    /** @return HasMany<HealthLog, $this> */
    public function healthLogs(): HasMany
    {
        return $this->hasMany(HealthLog::class);
    }

    /** @return HasMany<MonitoredSystemHealthHour, $this> */
    public function healthHours(): HasMany
    {
        return $this->hasMany(MonitoredSystemHealthHour::class);
    }

    /**
     * The most recent BeaconX report (one query for many systems when eager loaded).
     *
     * @return HasOne<HealthLog, $this>
     */
    public function latestHealthLog(): HasOne
    {
        return $this->hasOne(HealthLog::class)->latestOfMany();
    }

    /** @return HasMany<MonitoredSystemBeaconError, $this> */
    public function beaconErrors(): HasMany
    {
        return $this->hasMany(MonitoredSystemBeaconError::class);
    }

    /** @return HasMany<MonitoredSystemAgentSnapshot, $this> */
    public function agentSnapshots(): HasMany
    {
        return $this->hasMany(MonitoredSystemAgentSnapshot::class);
    }

    /** @return HasMany<MonitoredSystemPackage, $this> */
    public function packages(): HasMany
    {
        return $this->hasMany(MonitoredSystemPackage::class);
    }

    /** @return HasMany<MonitoredSystemNpmPackage, $this> */
    public function npmPackages(): HasMany
    {
        return $this->hasMany(MonitoredSystemNpmPackage::class);
    }

    /** @return HasMany<IspNotification, $this> */
    public function ispNotifications(): HasMany
    {
        return $this->hasMany(IspNotification::class);
    }

    /** @return HasMany<MonitoredSystemCronJob, $this> */
    public function cronJobs(): HasMany
    {
        return $this->hasMany(MonitoredSystemCronJob::class);
    }

    /** @return HasMany<MonitoredSystemCronJobRun, $this> */
    public function cronJobRuns(): HasMany
    {
        return $this->hasMany(MonitoredSystemCronJobRun::class);
    }

    /** @return HasMany<MonitoredSystemCronJobDay, $this> */
    public function cronJobDays(): HasMany
    {
        return $this->hasMany(MonitoredSystemCronJobDay::class);
    }

    /**
     * True when this system is monitored only via BeaconX heartbeats,
     * with no HTTP check to derive an uptime percentage from.
     */
    public function getIsBeaconOnlyAttribute(): bool
    {
        return (bool) $this->enable_beaconx_monitoring
            && ! $this->http_checks_enabled;
    }

    /** @return BelongsToMany<AlertContact, $this> */
    public function alertContacts(): BelongsToMany
    {
        return $this->belongsToMany(AlertContact::class);
    }

    /**
     * The server this system is hosted on.
     *
     * @return BelongsTo<Server, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /**
     * HTTP-monitored sites on the same server as $site (including $site): the same
     * assigned server, else — for sites without one — the same resolved address.
     * Matches how combined alerts are grouped.
     *
     * @param  Builder<MonitoredSystem>  $query
     * @return Builder<MonitoredSystem>
     */
    public function scopeSharingServerWith(Builder $query, MonitoredSystem $site): Builder
    {
        $query->where('is_active', true)
            ->where('type', 'Website')
            ->where('http_checks_enabled', true);

        return match (true) {
            $site->server_id !== null => $query->where('server_id', $site->server_id),
            $site->resolved_ip !== null => $query->whereNull('server_id')->where('resolved_ip', $site->resolved_ip),
            default => $query->whereKey($site->id),
        };
    }

    /**
     * Who acknowledged the current (or last) outage.
     *
     * @return BelongsTo<User, $this>
     */
    public function outageAcknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outage_acknowledged_by');
    }

    /**
     * Down now, and someone acknowledged this outage after it started. An older
     * acknowledgement belongs to a previous outage and no longer counts.
     */
    public function isOutageAcknowledged(): bool
    {
        return $this->is_online === false
            && $this->outage_acknowledged_at !== null
            && ($this->last_downtime_at === null || $this->outage_acknowledged_at->greaterThanOrEqualTo($this->last_downtime_at));
    }

    /**
     * Whether the current outage was already escalated to the people on call: an
     * escalation older than the outage belongs to a previous one.
     */
    public function isOutageEscalated(): bool
    {
        return $this->escalated_at !== null
            && ($this->last_downtime_at === null || $this->escalated_at->greaterThanOrEqualTo($this->last_downtime_at));
    }

    /**
     * For display: adds outage_acknowledged and outage_acknowledged_by_name. The
     * relation would serialise over the outage_acknowledged_by column, so only
     * the name is sent. These are not columns: do not save the model afterwards.
     */
    public function withOutageAcknowledgement(): static
    {
        $acknowledged = $this->isOutageAcknowledged();
        $name = $acknowledged ? $this->loadMissing('outageAcknowledgedBy:id,name')->outageAcknowledgedBy?->name : null;

        $this->setAttribute('outage_acknowledged', $acknowledged);
        $this->setAttribute('outage_acknowledged_by_name', $name);
        $this->unsetRelation('outageAcknowledgedBy');

        return $this;
    }

    /**
     * Record that $user is dealing with the current outage.
     */
    public function acknowledgeOutage(User $user): void
    {
        $this->forceFill([
            'outage_acknowledged_at' => now(),
            'outage_acknowledged_by' => $user->id,
        ])->save();
    }

    /**
     * Systems being monitored that are offline right now: what the dashboard's
     * "Down now" and the Alerts nav badge count.
     *
     * @param  Builder<MonitoredSystem>  $query
     * @return Builder<MonitoredSystem>
     */
    public function scopeDownNow(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_online', false);
    }

    /**
     * Systems in one environment, or every system for null ("all").
     *
     * @param  Builder<MonitoredSystem>  $query
     * @return Builder<MonitoredSystem>
     */
    public function scopeInEnvironment(Builder $query, ?Environment $environment): Builder
    {
        return $environment === null ? $query : $query->where('env_type', $environment->value);
    }

    /**
     * The environment this system runs in, or null when it has none.
     */
    public function environment(): ?Environment
    {
        return Environment::fromValue($this->env_type);
    }

    /**
     * The Resolv tickets opened for this system's outages.
     *
     * @return HasMany<ResolvOutageTicket, $this>
     */
    public function resolvOutageTickets(): HasMany
    {
        return $this->hasMany(ResolvOutageTicket::class);
    }

    /**
     * The Telegram posts of this system's outage alerts.
     *
     * @return HasMany<TelegramIncidentPost, $this>
     */
    public function telegramIncidentPosts(): HasMany
    {
        return $this->hasMany(TelegramIncidentPost::class);
    }

    /**
     * The GitHub repository this system is built from, if linked.
     *
     * @return BelongsTo<GitHubRepository, $this>
     */
    public function githubRepository(): BelongsTo
    {
        return $this->belongsTo(GitHubRepository::class);
    }

    /**
     * Get the ISP that this monitored system belongs to
     *
     * @return BelongsTo<Isp, $this>
     */
    public function isp(): BelongsTo
    {
        return $this->belongsTo(Isp::class);
    }

    /** @return BelongsTo<TelegramConfig, $this> */
    public function telegramConfig(): BelongsTo
    {
        return $this->belongsTo(TelegramConfig::class);
    }

    /**
     * Add a response time to the collection (keep last 10)
     */
    public function addResponseTime(float $responseTime): void
    {
        $times = $this->response_times ?? [];
        array_unshift($times, $responseTime);

        // Keep only the last 10 response times
        if (count($times) > 10) {
            $times = array_slice($times, 0, 10);
        }

        $this->response_times = $times;
    }

    /**
     * Get average response time
     */
    public function averageResponseTime(): float
    {
        if (empty($this->response_times)) {
            return 0;
        }

        return array_sum($this->response_times) / count($this->response_times);
    }

    /**
     * Record a successful HTTP probe. Touches only the HTTP signal; the overall
     * status is derived, so a silent beacon keeps the system Down.
     */
    public function markHttpOnline(float $responseTime): void
    {
        $this->http_online = true;
        $this->consecutive_failures = 0;
        $this->last_checked_at = now();
        $this->addResponseTime($responseTime);
        $this->recomputeOverallStatus();
        $this->save();
    }

    /**
     * Record a confirmed HTTP failure (consecutive_failures counts HTTP probes only).
     */
    public function markHttpOffline(): void
    {
        $this->http_online = false;
        $this->consecutive_failures = (int) $this->consecutive_failures + 1;
        $this->last_checked_at = now();
        $this->recomputeOverallStatus();
        $this->save();
    }

    /**
     * Activate or deactivate monitoring, keeping all monitoring state consistent.
     * Deactivating closes any open silence so inactive time is not counted as
     * downtime. Reactivating starts both signals afresh (unknown / pending until
     * the next probe or beacon) and clears failure counters and alert stamps, so
     * stale state from before the pause cannot trigger spurious "back online"
     * alerts. Logs the change. Call inside a transaction.
     */
    public function setActive(bool $active): void
    {
        if ($this->is_active === $active) {
            return;
        }

        $this->beaconErrors()
            ->where('type', 'silence')
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);

        if ($active) {
            $this->http_online = null;
            $this->beacon_online = null;
            $this->consecutive_failures = 0;
            $this->last_alert_sent_at = null;
            $this->recomputeOverallStatus();
        }

        $this->is_active = $active;
        $this->save();

        $this->logActiveStateChange($active);
    }

    /**
     * Log an active state change
     */
    public function logActiveStateChange(bool $isActive): void
    {
        $this->activeLogs()->create([
            'changed_at' => now(),
            'is_active' => $isActive,
        ]);
    }

    /**
     * Rows of monitoring history attached to this system, keyed by a human label.
     * Used to refuse permanent deletion, which would otherwise wipe or orphan them.
     *
     * @return array<string, int>
     */
    public function historyCounts(): array
    {
        return array_filter([
            'status checks' => $this->statusLogs()->count(),
            'health logs' => $this->healthLogs()->count(),
            'errors' => $this->errors()->count(),
            'beacon errors' => $this->beaconErrors()->count(),
            'alerts' => $this->alerts()->count(),
            'active-state changes' => $this->activeLogs()->count(),
            'Resolv outage tickets' => $this->resolvOutageTickets()->count(),
            'Telegram incident posts' => $this->telegramIncidentPosts()->count(),
            'package records' => $this->packages()->count(),
            'npm package records' => $this->npmPackages()->count(),
            'security scans' => $this->securityScans()->count(),
            'ISP notifications' => $this->ispNotifications()->count(),
        ]);
    }

    public function hasHistory(): bool
    {
        return $this->historyCounts() !== [];
    }

    /**
     * Update uptime cache for this system
     */
    public function updateUptimeCache(): void
    {
        $this->uptime_30d = app(UptimeCalculatorService::class)->calculate($this);
        $this->save();
    }

    /**
     * Generate a new API token for this monitored system. Only its hash is stored,
     * so the returned plaintext is the one chance to show it.
     */
    public function generateApiToken(): string
    {
        $token = 'ms_'.$this->id.'_'.Str::random(64);
        $this->update(['api_token' => $token]);

        return $token;
    }

    /**
     * The stored form of a beacon token. A plain SHA-256 is enough: tokens are 64
     * random characters, so there is nothing to brute-force, and the lookup by
     * hash stays a single indexed query.
     */
    public static function hashApiToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Tokens are never stored in plaintext: assigning one stores its hash and the
     * recognisable prefix used as a hint.
     */
    public function setApiTokenAttribute(?string $token): void
    {
        $this->attributes['api_token'] = $token === null ? null : self::hashApiToken($token);
        $this->attributes['api_token_hint'] = $token === null ? null : substr($token, 0, self::API_TOKEN_HINT_LENGTH);
    }

    /**
     * Update the last beacon timestamp
     */
    public function updateLastBeacon(): void
    {
        $this->update(['last_beacon_at' => now()]);
    }

    /**
     * Check if the API token is valid
     */
    public function hasValidToken(string $token): bool
    {
        return $this->api_token !== null && hash_equals($this->api_token, self::hashApiToken($token));
    }

    /**
     * Derive status / is_online from the per-signal states: the system is Down
     * when either HTTP or the beacon is confirmed down (NULL = not monitored /
     * pending, which never makes a system Down). Stamps last_downtime_at on the
     * Up -> Down transition. Does not save.
     */
    public function recomputeOverallStatus(): void
    {
        $online = $this->http_online !== false && $this->beacon_online !== false;

        if (! $online && $this->is_online !== false) {
            $this->last_downtime_at = now();
        }

        $this->is_online = $online;
        $this->status = $online ? 'Up' : 'Down';
    }

    /**
     * Which signals currently hold the system Down.
     *
     * @return list<'http'|'beacon'>
     */
    public function getDownSourcesAttribute(): array
    {
        return array_values(array_filter([
            $this->http_online === false ? 'http' : null,
            $this->beacon_online === false ? 'beacon' : null,
        ]));
    }

    /**
     * Enough of the token to recognise it ("ms_28_aT…") without revealing it.
     */
    public function getApiTokenHintAttribute(?string $hint): ?string
    {
        return $hint ? $hint.'…' : null;
    }

    public function getBeaconPendingAttribute(): bool
    {
        return $this->isBeaconPending();
    }

    /**
     * Human-readable overall state for alert messages, e.g. "Down (beacon silent)".
     */
    public function overallStatusSummary(): string
    {
        $reasons = array_map(fn (string $source) => match ($source) {
            'http' => 'HTTP check failing',
            'beacon' => 'beacon silent',
        }, $this->down_sources);

        return $reasons === [] ? 'Up' : 'Down ('.implode(' and ', $reasons).')';
    }

    /**
     * How often the BeaconX agent actually reports: the median gap between its most
     * recent health logs (the median ignores the odd outage or backlog burst).
     * Null until there are enough beacons to tell.
     */
    public function observedBeaconIntervalSeconds(int $sample = self::BEACON_INTERVAL_SAMPLE_SIZE): ?int
    {
        $times = $this->healthLogs()->latest('id')->limit($sample)->pluck('created_at');

        if ($times->count() < 3) {
            return null;
        }

        $gaps = $times->sliding(2)
            ->map(fn ($pair) => abs($pair->first()->diffInSeconds($pair->last())))
            ->sort()
            ->values();

        return (int) round($gaps->median());
    }

    /**
     * Beacon monitoring is on but the agent has never reported (e.g. it is not
     * installed yet). That is "pending", not an outage.
     */
    public function isBeaconPending(): bool
    {
        return $this->enable_beaconx_monitoring && $this->last_beacon_at === null;
    }

    /**
     * Whether the BeaconX agent is overdue: no beacon within this system's own
     * threshold, or the global one when the system has none. A pending agent
     * (never reported) is not silent.
     */
    public function isBeaconSilent(int $globalThresholdMinutes, ?Carbon $now = null): bool
    {
        if ($this->last_beacon_at === null) {
            return false;
        }

        $threshold = $this->beacon_silence_threshold_minutes ?? $globalThresholdMinutes;
        $now ??= now();

        return $this->last_beacon_at->lessThan($now->copy()->subMinutes($threshold));
    }

    /**
     * Beacon down/up alerts go out only when enabled for this system and not
     * muted by an active maintenance window.
     */
    public function shouldSendBeaconAlerts(): bool
    {
        return (bool) $this->beacon_alerts_enabled
            && ! ($this->isInMaintenance() && $this->maintenance_suppress_alerts);
    }

    public function isInMaintenance(): bool
    {
        if (! $this->maintenance_starts_at || ! $this->maintenance_ends_at) {
            return false;
        }

        return now()->between($this->maintenance_starts_at, $this->maintenance_ends_at);
    }
}
