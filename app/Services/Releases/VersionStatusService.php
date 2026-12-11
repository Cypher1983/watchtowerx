<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ProductRelease;
use Illuminate\Support\Collection;

/**
 * Rates a reported version (PHP, Laravel, BeaconX) against the release lines
 * releases:sync keeps: end of life, security fixes only, behind the newest
 * version, or current.
 */
class VersionStatusService
{
    public const STATUS_CURRENT = 'current';

    public const STATUS_OUTDATED = 'outdated';

    public const STATUS_SECURITY_ONLY = 'security_only';

    public const STATUS_EOL = 'eol';

    public const STATUS_UNKNOWN = 'unknown';

    /** End of life this close is flagged ahead of time. */
    private const EOL_WARNING_DAYS = 90;

    /** The numeric part of a reported version: "v9.1.0" → 9.1.0, "8.4.27-1ubuntu" → 8.4.27. */
    private const VERSION_PATTERN = '/^v?(\d+)(?:\.(\d+))?(?:\.(\d+))?/';

    /** @var Collection<int, ProductRelease>|null Loaded once; the table is small. */
    private ?Collection $releases = null;

    /**
     * The version's rating, or null when nothing was reported.
     *
     * @return array{status: string, latest: ?string, support_ends_on: ?string, eol_on: ?string, eol_soon: bool}|null
     */
    public function rate(string $product, ?string $version): ?array
    {
        if ($version === null || trim($version) === '') {
            return null;
        }

        if (preg_match(self::VERSION_PATTERN, trim($version), $parts) !== 1) {
            return $this->unknown();
        }

        $line = $this->lineOf($product, $parts);

        if ($line === null) {
            return $this->unknown();
        }

        $latest = $product === ProductRelease::PRODUCT_BEACONX ? $this->newestOf($product) : $line->latest;
        $reported = implode('.', array_filter(array_slice($parts, 1), fn (string $part) => $part !== ''));
        $today = today();

        $status = match (true) {
            $line->eol_reached || ($line->eol_on !== null && $line->eol_on->lte($today)) => self::STATUS_EOL,
            $line->support_ends_on !== null && $line->support_ends_on->lte($today) => self::STATUS_SECURITY_ONLY,
            $latest !== null && version_compare($reported, $latest, '<') => self::STATUS_OUTDATED,
            default => self::STATUS_CURRENT,
        };

        return [
            'status' => $status,
            'latest' => $latest,
            'support_ends_on' => $line->support_ends_on?->toDateString(),
            'eol_on' => $line->eol_on?->toDateString(),
            'eol_soon' => $status !== self::STATUS_EOL
                && $line->eol_on !== null
                && $line->eol_on->lte($today->copy()->addDays(self::EOL_WARNING_DAYS)),
        ];
    }

    /**
     * The release line a version belongs to: "major.minor" (PHP 8.4, Laravel 5.8)
     * where the product has one, else "major" (Laravel 12, BeaconX 9).
     *
     * @param  array<int, string>  $parts
     */
    private function lineOf(string $product, array $parts): ?ProductRelease
    {
        $lines = $this->releases()->where('product', $product)->keyBy('cycle');
        $minor = $parts[2] ?? '';

        return ($minor !== '' ? $lines->get("{$parts[1]}.{$minor}") : null) ?? $lines->get($parts[1]);
    }

    /** The newest version of any line: BeaconX supports only its newest release. */
    private function newestOf(string $product): ?string
    {
        return $this->releases()
            ->where('product', $product)
            ->pluck('latest')
            ->filter()
            ->reduce(fn (?string $newest, string $latest) => $newest === null || version_compare($latest, $newest, '>') ? $latest : $newest);
    }

    /**
     * @return Collection<int, ProductRelease>
     */
    private function releases(): Collection
    {
        return $this->releases ??= ProductRelease::all();
    }

    /**
     * @return array{status: string, latest: null, support_ends_on: null, eol_on: null, eol_soon: false}
     */
    private function unknown(): array
    {
        return ['status' => self::STATUS_UNKNOWN, 'latest' => null, 'support_ends_on' => null, 'eol_on' => null, 'eol_soon' => false];
    }
}
