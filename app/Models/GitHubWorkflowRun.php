<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One workflow run on a repository's default branch.
 */
class GitHubWorkflowRun extends Model
{
    public const STATUS_COMPLETED = 'completed';

    /** Conclusions that count as a broken build. */
    public const FAILING_CONCLUSIONS = ['failure', 'timed_out', 'startup_failure'];

    protected $table = 'github_workflow_runs';

    protected $fillable = [
        'github_repository_id',
        'run_id',
        'workflow_name',
        'run_number',
        'display_title',
        'head_branch',
        'head_sha',
        'event',
        'actor',
        'status',
        'conclusion',
        'html_url',
        'run_started_at',
        'completed_at',
    ];

    protected $casts = [
        'github_repository_id' => 'integer',
        'run_id' => 'integer',
        'run_number' => 'integer',
        'run_started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<GitHubRepository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitHubRepository::class, 'github_repository_id');
    }

    public function isFailing(): bool
    {
        return in_array($this->conclusion, self::FAILING_CONCLUSIONS, true);
    }
}
