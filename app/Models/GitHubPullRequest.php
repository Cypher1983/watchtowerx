<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One pull request. Kept after it closes or merges.
 */
class GitHubPullRequest extends Model
{
    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_CHANGES_REQUESTED = 'changes_requested';

    public const REVIEW_REQUIRED = 'review_required';

    protected $table = 'github_pull_requests';

    protected $fillable = [
        'github_repository_id',
        'github_id',
        'number',
        'title',
        'author',
        'html_url',
        'draft',
        'review_state',
        'opened_at',
        'github_updated_at',
        'closed_at',
        'merged_at',
    ];

    protected $casts = [
        'github_repository_id' => 'integer',
        'github_id' => 'integer',
        'number' => 'integer',
        'draft' => 'boolean',
        'opened_at' => 'datetime',
        'github_updated_at' => 'datetime',
        'closed_at' => 'datetime',
        'merged_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<GitHubRepository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitHubRepository::class, 'github_repository_id');
    }

    /**
     * @param  Builder<GitHubPullRequest>  $query
     * @return Builder<GitHubPullRequest>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }
}
