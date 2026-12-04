<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Open security alert counts for one repository, tool and day.
 */
class GitHubAlertSnapshot extends Model
{
    public const TOOL_DEPENDABOT = 'dependabot';

    public const TOOL_CODE_SCANNING = 'code_scanning';

    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    protected $table = 'github_alert_snapshots';

    protected $fillable = [
        'github_repository_id',
        'captured_on',
        'tool',
        'critical',
        'high',
        'medium',
        'low',
    ];

    protected $casts = [
        'github_repository_id' => 'integer',
        'captured_on' => 'date',
        'critical' => 'integer',
        'high' => 'integer',
        'medium' => 'integer',
        'low' => 'integer',
    ];

    /**
     * @return BelongsTo<GitHubRepository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(GitHubRepository::class, 'github_repository_id');
    }
}
