<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use RuntimeException;

/**
 * Stops a sync run part-way: GitHub hit its rate limit or could not be reached,
 * so carrying on would only waste requests.
 */
final class GitHubSyncAborted extends RuntimeException
{
    public static function from(GitHubResponse $response): self
    {
        return new self($response->error ?? 'GitHub could not be reached.');
    }
}
