<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Something about a site or server that weakens its security, as a finding
 * source last saw it. Rows are history: a finding that goes away is resolved
 * and reopens if it comes back; nothing is deleted.
 */
class SecurityFinding extends Model
{
    /** Morph aliases, registered in AppServiceProvider. */
    public const SUBJECT_SITE = 'site';

    public const SUBJECT_SERVER = 'server';

    /** Least to most severe. */
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    protected $fillable = [
        'subject_type',
        'subject_id',
        'source',
        'fingerprint',
        'severity',
        'title',
        'recommendation',
        'details',
        'first_seen_at',
        'last_seen_at',
        'resolved_at',
        'reopened_count',
        'alerted_at',
    ];

    protected $casts = [
        'subject_id' => 'integer',
        'details' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
        'reopened_count' => 'integer',
        'alerted_at' => 'datetime',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<SecurityFinding>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * Findings of this severity or worse.
     *
     * @param  Builder<SecurityFinding>  $query
     */
    public function scopeAtLeast(Builder $query, string $severity): void
    {
        $query->whereIn('severity', array_slice(self::SEVERITIES, self::rank($severity)));
    }

    /**
     * 0 for low up to 3 for critical; an unknown severity counts as low.
     */
    public static function rank(string $severity): int
    {
        $rank = array_search($severity, self::SEVERITIES, true);

        return $rank === false ? 0 : $rank;
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }
}
