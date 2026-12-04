<?php

declare(strict_types=1);

namespace App\Services\GitHub;

/**
 * What the Repos page shows: whether GitHub is connected, how the last syncs
 * went, and the repositories WatchTowerX keeps.
 */
class RepositoryOverviewService
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly GitHubSyncService $sync,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return [
            'connected' => $this->github->isConfigured(),
            'enabled' => $this->github->isEnabled(),
            'organisation' => app_config('github_organisation'),
            'sync' => [
                ...$this->sync->status(),
                'rate_limited_until' => $this->github->rateLimitedUntil()?->toIso8601String(),
            ],
        ];
    }
}
