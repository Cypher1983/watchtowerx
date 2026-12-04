<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A repository the GitHub App can see. Soft-deleted when it disappears from
 * GitHub, so its history stays.
 */
class GitHubRepository extends Model
{
    use SoftDeletes;

    public const DEPLOY_SIGNAL_AUTO = 'auto';

    public const DEPLOY_SIGNAL_DEPLOYMENTS = 'deployments';

    public const DEPLOY_SIGNAL_RELEASES = 'releases';

    public const DEPLOY_SIGNAL_MERGES = 'merges';

    public const DEPLOY_SIGNALS = [
        self::DEPLOY_SIGNAL_AUTO,
        self::DEPLOY_SIGNAL_DEPLOYMENTS,
        self::DEPLOY_SIGNAL_RELEASES,
        self::DEPLOY_SIGNAL_MERGES,
    ];

    protected $table = 'github_repositories';

    protected $fillable = [
        'github_id',
        'name',
        'full_name',
        'html_url',
        'visibility',
        'default_branch',
        'archived',
        'pushed_at',
        'deploy_signal',
        'synced_at',
    ];

    protected $casts = [
        'github_id' => 'integer',
        'archived' => 'boolean',
        'pushed_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    /**
     * @return HasMany<GitHubWorkflowRun, $this>
     */
    public function workflowRuns(): HasMany
    {
        return $this->hasMany(GitHubWorkflowRun::class, 'github_repository_id');
    }

    /**
     * @return HasMany<GitHubPullRequest, $this>
     */
    public function pullRequests(): HasMany
    {
        return $this->hasMany(GitHubPullRequest::class, 'github_repository_id');
    }

    /**
     * @return HasMany<GitHubDeploy, $this>
     */
    public function deploys(): HasMany
    {
        return $this->hasMany(GitHubDeploy::class, 'github_repository_id');
    }

    /**
     * The monitored systems built from this repository.
     *
     * @return HasMany<MonitoredSystem, $this>
     */
    public function monitoredSystems(): HasMany
    {
        return $this->hasMany(MonitoredSystem::class, 'github_repository_id');
    }

    /**
     * @return HasMany<GitHubAlertSnapshot, $this>
     */
    public function alertSnapshots(): HasMany
    {
        return $this->hasMany(GitHubAlertSnapshot::class, 'github_repository_id');
    }
}
