<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemNpmPackage;
use App\Models\MonitoredSystemPackage;
use Carbon\CarbonInterface;
use Closure;
use Composer\Semver\Comparator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use UnexpectedValueException;

/**
 * What a system has installed, from the package rows its BeaconX agent keeps
 * up to date (Composer, and npm from BeaconX 9.4), and what changed lately: a
 * version removed in the same report another version of the package arrived
 * is one upgrade or downgrade. The first list a system reported is not a
 * change, so a new site does not show every package as just added.
 */
class PackageInventoryService
{
    /** How far back the recent changes go. */
    public const CHANGE_DAYS = 30;

    /** Installed versions sent to the page per ecosystem; a lock file rarely holds more. */
    public const MAX_INSTALLED = 2000;

    /** Recent changes sent to the page per ecosystem, newest first. */
    public const MAX_CHANGES = 200;

    /**
     * @return array{change_days: int, composer: ?array<string, mixed>, npm: ?array<string, mixed>}
     */
    public function forSystem(MonitoredSystem $system, CarbonInterface $now): array
    {
        return [
            'change_days' => self::CHANGE_DAYS,
            'composer' => $system->packages_reported_at === null
                ? null
                : $this->ecosystem(fn (): HasMany => $system->packages(), $system->packages_reported_at, $now),
            'npm' => $system->npm_packages_reported_at === null
                ? null
                : $this->ecosystem(fn (): HasMany => $system->npmPackages(), $system->npm_packages_reported_at, $now),
        ];
    }

    /**
     * @param  Closure(): (HasMany<MonitoredSystemPackage, MonitoredSystem>|HasMany<MonitoredSystemNpmPackage, MonitoredSystem>)  $rows
     * @return array{reported_at: string, installed_total: int, installed: list<array{name: string, version: string, since: ?string}>, changes: list<array<string, mixed>>}
     */
    private function ecosystem(Closure $rows, CarbonInterface $reportedAt, CarbonInterface $now): array
    {
        $installed = $rows()->whereNull('removed_at')
            ->orderBy('name')
            ->limit(self::MAX_INSTALLED)
            ->get(['name', 'version', 'first_seen_at'])
            ->map(fn (MonitoredSystemPackage|MonitoredSystemNpmPackage $row): array => [
                'name' => $row->name,
                'version' => $row->version,
                'since' => $row->first_seen_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'reported_at' => $reportedAt->toIso8601String(),
            'installed_total' => $rows()->whereNull('removed_at')->count(),
            'installed' => $installed,
            'changes' => $this->changes($rows, $now->copy()->subDays(self::CHANGE_DAYS)),
        ];
    }

    /**
     * @param  Closure(): (HasMany<MonitoredSystemPackage, MonitoredSystem>|HasMany<MonitoredSystemNpmPackage, MonitoredSystem>)  $rows
     * @return list<array{kind: string, name: string, from: ?string, to: ?string, at: string}>
     */
    private function changes(Closure $rows, CarbonInterface $since): array
    {
        $firstList = $rows()->min('first_seen_at');

        $added = $rows()->where('first_seen_at', '>=', $since)
            ->when($firstList !== null, fn ($query) => $query->where('first_seen_at', '>', $firstList))
            ->get(['name', 'version', 'first_seen_at']);

        $removed = $rows()->whereNotNull('removed_at')
            ->where('removed_at', '>=', $since)
            ->get(['name', 'version', 'removed_at']);

        // A version that left in the report another version of the package arrived.
        $replacedBy = $removed->keyBy(fn ($row): string => $row->name.'|'.$row->removed_at?->toIso8601String());
        $changes = [];

        foreach ($added as $row) {
            $key = $row->name.'|'.$row->first_seen_at->toIso8601String();
            $previous = $replacedBy->pull($key);

            $changes[] = [
                'kind' => $previous === null ? 'added' : $this->direction($previous->version, $row->version),
                'name' => $row->name,
                'from' => $previous?->version,
                'to' => $row->version,
                'at' => (string) $row->first_seen_at->toIso8601String(),
            ];
        }

        foreach ($replacedBy as $row) {
            $changes[] = [
                'kind' => 'removed',
                'name' => $row->name,
                'from' => $row->version,
                'to' => null,
                'at' => (string) $row->removed_at?->toIso8601String(),
            ];
        }

        usort($changes, fn (array $a, array $b): int => [$b['at'], $a['name']] <=> [$a['at'], $b['name']]);

        return array_slice($changes, 0, self::MAX_CHANGES);
    }

    /** upgraded, downgraded, or changed when a version is not one semver can compare (dev-main). */
    private function direction(string $from, string $to): string
    {
        try {
            return match (true) {
                Comparator::greaterThan($to, $from) => 'upgraded',
                Comparator::lessThan($to, $from) => 'downgraded',
                default => 'changed',
            };
        } catch (UnexpectedValueException) {
            return 'changed';
        }
    }
}
