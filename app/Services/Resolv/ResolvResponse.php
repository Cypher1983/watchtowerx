<?php

declare(strict_types=1);

namespace App\Services\Resolv;

/**
 * The outcome of one call to Resolv. A failed call carries the reason instead
 * of throwing, so a Resolv outage never breaks a WatchTowerX page or job.
 */
final class ResolvResponse
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?int $status = null,
        public readonly array $body = [],
        public readonly ?string $error = null,
    ) {}

    public static function failed(string $error, ?int $status = null): self
    {
        return new self(false, $status, [], $error);
    }

    public function data(): mixed
    {
        return $this->body['data'] ?? null;
    }
}
