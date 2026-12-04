<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\GitHub\GitHubSyncService;
use Illuminate\Console\Command;

/**
 * Pulls what changed in the GitHub organisation: repositories, default-branch
 * runs, pull requests, deploys and (hourly) security alert counts.
 */
class SyncGitHub extends Command
{
    protected $signature = 'github:sync';

    protected $description = 'Sync repositories, builds, deploys, pull requests and security alert counts from GitHub';

    public function handle(GitHubSyncService $sync): int
    {
        $result = $sync->sync();

        if ($result->skipped) {
            $this->line($result->error ?? 'Skipped.');

            return self::SUCCESS;
        }

        if (! $result->ok) {
            $this->error('GitHub sync stopped: '.$result->error);

            return self::FAILURE;
        }

        $this->info("Synced {$result->repositories} repositories.");

        return self::SUCCESS;
    }
}
