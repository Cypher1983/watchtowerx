<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use Carbon\CarbonImmutable;

/**
 * The outcome of one call to GitHub. A failed call carries the reason instead
 * of throwing, so a GitHub outage never breaks a WatchTowerX page or job.
 */
final class GitHubResponse
{
    /**
     * @param  array<int|string, mixed>  $body
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?int $status = null,
        public readonly array $body = [],
        public readonly ?string $error = null,
        public readonly bool $notModified = false,
        public readonly ?CarbonImmutable $rateLimitedUntil = null,
    ) {}

    public static function failed(string $error, ?int $status = null): self
    {
        return new self(false, $status, [], $error);
    }

    /**
     * GitHub answered 304: nothing changed since the ETag WatchTowerX last saw.
     */
    public static function unchanged(): self
    {
        return new self(true, 304, [], null, true);
    }

    public static function rateLimited(CarbonImmutable $until): self
    {
        return new self(false, 403, [], 'GitHub\'s request limit was reached. Sync resumes at '.$until->format('H:i').'.', false, $until);
    }

    public function isRateLimited(): bool
    {
        return $this->rateLimitedUntil !== null;
    }

    /**
     * GitHub refused for lack of a permission the app was not granted (403 or 404 on a known path).
     */
    public function isForbidden(): bool
    {
        return ! $this->ok && ! $this->isRateLimited() && in_array($this->status, [403, 404], true);
    }
}
