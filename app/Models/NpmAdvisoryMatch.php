<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * OSV.dev's answer that an advisory affects one exact npm package version.
 * When OSV stops giving it (an advisory corrected), unmatched_at is set; a
 * match given again is cleared. Never deleted.
 *
 * @property int $id
 * @property int $npm_advisory_id
 * @property string $package_name
 * @property string $version
 * @property Carbon $first_matched_at
 * @property Carbon $last_matched_at
 * @property Carbon|null $unmatched_at
 */
class NpmAdvisoryMatch extends Model
{
    protected $fillable = [
        'npm_advisory_id',
        'package_name',
        'version',
        'first_matched_at',
        'last_matched_at',
        'unmatched_at',
    ];

    protected $casts = [
        'first_matched_at' => 'datetime',
        'last_matched_at' => 'datetime',
        'unmatched_at' => 'datetime',
    ];

    /** @return BelongsTo<NpmAdvisory, $this> */
    public function advisory(): BelongsTo
    {
        return $this->belongsTo(NpmAdvisory::class, 'npm_advisory_id');
    }

    /**
     * Matches OSV still gives, of advisories not withdrawn.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('unmatched_at')
            ->whereHas('advisory', fn (Builder $advisory) => $advisory->whereNull('withdrawn_at'));
    }
}
