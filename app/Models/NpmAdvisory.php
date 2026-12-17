<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A security advisory OSV.dev lists for npm packages (usually a GitHub
 * advisory, GHSA-…). Reference data: refreshed in place, never deleted; a
 * withdrawn advisory keeps its row with withdrawn_at.
 *
 * @property int $id
 * @property string $advisory_id
 * @property string $title
 * @property string|null $link
 * @property string|null $cve
 * @property string|null $severity
 * @property Carbon|null $published_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon $fetched_at
 */
class NpmAdvisory extends Model
{
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    protected $fillable = [
        'advisory_id',
        'title',
        'link',
        'cve',
        'severity',
        'published_at',
        'withdrawn_at',
        'fetched_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'fetched_at' => 'datetime',
    ];

    /** @return HasMany<NpmAdvisoryMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(NpmAdvisoryMatch::class);
    }
}
