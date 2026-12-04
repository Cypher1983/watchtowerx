<?php

declare(strict_types=1);

namespace App\Services\GitHub;

/**
 * What one sync run did: how many repositories it refreshed, or why it stopped.
 */
final class GitHubSyncResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $repositories = 0,
        public readonly ?string $error = null,
        public readonly bool $skipped = false,
    ) {}

    public static function skipped(string $reason): self
    {
        return new self(true, 0, $reason, true);
    }

    public static function failed(string $error): self
    {
        return new self(false, 0, $error);
    }
}
