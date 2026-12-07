<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One deploy of a repository, from the signal it ships by.
 */
class GitHubDeploy extends Model
{
    public const SOURCE_DEPLOYMENT = 'deployment';

    public const SOURCE_RELEASE = 'release';

    public const SOURCE_MERGE = 'merge';

    protected $table = 'github_deploys';

    protected $fillable = [
        'github_repository_id',
        'source',
        'source_id',
        'name',
        'ref',
        'sha',
        'environment',
        'actor',
        'html_url',
        'deployed_at',
    ];

    protected $casts = [
        'github_repository_id' => 'integer',
        'deployed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<GitHubRepository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitHubRepository::class, 'github_repository_id');
    }
}
