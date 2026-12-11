<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use Composer\Semver\Semver;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Finds the installed packages that security advisories affect, by matching
 * each installed version against the advisory's ranges the way Composer's own
 * audit does. A branch version (dev-main) matches no range.
 */
class VulnerablePackageService
{
    /** Worst first, for sorting; an advisory without a severity sorts last. */
    private const SEVERITY_RANK = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    private const UNKNOWN_SEVERITY_RANK = 4;

    /** @var array<string, bool> */
    private array $matches = [];

    /**
     * The vulnerable packages of each system, worst first, keyed by system id.
     * Systems without any are left out.
     *
     * @param  list<int>  $systemIds
     * @return array<int, list<array{name: string, version: string, severity: ?string, advisories: list<array{advisory_id: string, title: string, link: ?string, cve: ?string, severity: ?string}>}>>
     */
    public function forSystems(array $systemIds): array
    {
        if ($systemIds === []) {
            return [];
        }

        $packages = MonitoredSystemPackage::installed()
            ->whereIn('monitored_system_id', $systemIds)
            ->orderBy('name')
            ->get(['monitored_system_id', 'name', 'version']);

        $advisories = PackageAdvisory::whereIn('package_name', $packages->pluck('name')->unique()->values())
            ->orderBy('advisory_id')
            ->get()
            ->groupBy('package_name');

        $result = [];

        foreach ($packages as $package) {
            $affecting = $this->affecting($package->version, $advisories->get($package->name, collect()));

            if ($affecting !== []) {
                $result[$package->monitored_system_id][] = [
                    'name' => $package->name,
                    'version' => $package->version,
                    'severity' => $affecting[0]['severity'],
                    'advisories' => $affecting,
                ];
            }
        }

        foreach ($result as &$vulnerable) {
            usort($vulnerable, fn (array $a, array $b) => self::rank($a['severity']) <=> self::rank($b['severity']));
        }

        return $result;
    }

    /**
     * @param  Collection<int, PackageAdvisory>  $advisories
     * @return list<array{advisory_id: string, title: string, link: ?string, cve: ?string, severity: ?string}> worst first
     */
    private function affecting(string $version, Collection $advisories): array
    {
        return $advisories
            ->filter(fn (PackageAdvisory $advisory) => $this->satisfies($version, $advisory->affected_versions))
            ->sortBy(fn (PackageAdvisory $advisory) => self::rank($advisory->severity))
            ->map(fn (PackageAdvisory $advisory) => [
                'advisory_id' => $advisory->advisory_id,
                'title' => $advisory->title,
                'link' => $advisory->link,
                'cve' => $advisory->cve,
                'severity' => $advisory->severity,
            ])
            ->values()
            ->all();
    }

    /** A version or range Composer cannot read affects nothing. */
    private function satisfies(string $version, string $constraint): bool
    {
        return $this->matches[$version."\0".$constraint] ??= (function () use ($version, $constraint): bool {
            try {
                return Semver::satisfies($version, $constraint);
            } catch (Throwable) {
                return false;
            }
        })();
    }

    /** Sort key for a severity, worst first; one without a severity sorts last. */
    public static function rank(?string $severity): int
    {
        return $severity !== null ? (self::SEVERITY_RANK[$severity] ?? self::UNKNOWN_SEVERITY_RANK) : self::UNKNOWN_SEVERITY_RANK;
    }
}
