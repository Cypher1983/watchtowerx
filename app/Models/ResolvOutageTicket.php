<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The Resolv ticket opened for one outage of a monitored system, or, for an
 * outage that began with another on the same server, the ticket it joined.
 */
class ResolvOutageTicket extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_OPENED = 'opened';

    public const STATUS_FAILED = 'failed';

    public const SOURCE = 'watchtowerx';

    /** Retry opens the ticket again. */
    public const RETRY_OPEN = 'open';

    /** Retry notes the outage on the ticket it joined again. */
    public const RETRY_GROUP_NOTE = 'group_note';

    /** Retry posts the recovery event again. */
    public const RETRY_RECOVERY = 'recovery';

    protected $fillable = [
        'monitored_system_id',
        'grouped_into_id',
        'application_slug',
        'status',
        'down_at',
        'recovered_at',
        'reference_id',
        'ticket_url',
        'opened_at',
        'last_error',
        'recovery_posted_at',
        'recovery_error',
    ];

    protected $casts = [
        'monitored_system_id' => 'integer',
        'grouped_into_id' => 'integer',
        'down_at' => 'datetime',
        'recovered_at' => 'datetime',
        'opened_at' => 'datetime',
        'recovery_posted_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    /**
     * The outage whose ticket this one joined; null when it has its own.
     *
     * @return BelongsTo<ResolvOutageTicket, $this>
     */
    public function groupedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'grouped_into_id');
    }

    /**
     * Outages that joined this one's ticket.
     *
     * @return HasMany<ResolvOutageTicket, $this>
     */
    public function groupMembers(): HasMany
    {
        return $this->hasMany(self::class, 'grouped_into_id');
    }

    public function isGrouped(): bool
    {
        return $this->grouped_into_id !== null;
    }

    /**
     * What Retry would do for this outage, or null when nothing failed or a
     * retry cannot help: an outage that joined a ticket which itself failed to
     * open waits for that ticket, whose retry brings it along.
     */
    public function retryAction(): ?string
    {
        if ($this->status === self::STATUS_FAILED) {
            if (! $this->isGrouped()) {
                return self::RETRY_OPEN;
            }

            return $this->groupedInto?->status === self::STATUS_OPENED ? self::RETRY_GROUP_NOTE : null;
        }

        if ($this->status === self::STATUS_OPENED && $this->recovered_at !== null
            && $this->recovery_posted_at === null && $this->recovery_error !== null) {
            return self::RETRY_RECOVERY;
        }

        return null;
    }

    /**
     * The reference Resolv deduplicates on: the same outage never opens two tickets.
     */
    public function externalRef(): string
    {
        return 'wtx-outage-'.$this->id;
    }

    /**
     * The reference the Resolv ticket was opened with, which every event on it
     * must carry (Resolv answers 409 otherwise): the shared outage's for an
     * outage that joined another's ticket, else its own.
     */
    public function ticketExternalRef(): string
    {
        return $this->isGrouped() && $this->groupedInto !== null
            ? $this->groupedInto->externalRef()
            : $this->externalRef();
    }

    /**
     * @param  Builder<ResolvOutageTicket>  $query
     * @return Builder<ResolvOutageTicket>
     */
    public function scopeOngoing(Builder $query): Builder
    {
        return $query->whereNull('recovered_at');
    }
}
