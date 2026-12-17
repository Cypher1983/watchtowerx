<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemNpmPackage;
use App\Models\NpmAdvisory;
use App\Models\NpmAdvisoryMatch;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * One finding per site and installed npm package that an OSV.dev advisory
 * affects (any of its installed versions), as severe as its worst advisory.
 */
final class NpmAdvisorySource implements FindingSource
{
    /** An advisory OSV gives no severity for still counts. */
    private const UNKNOWN_SEVERITY = 'medium';

    /** Advisories named in a recommendation; the rest are in the details. */
    private const NAMED_ADVISORIES = 3;

    /** The fingerprint column holds 191; a longer package name is hashed. */
    private const MAX_FINGERPRINT_NAME_LENGTH = 180;

    public function name(): string
    {
        return 'npm_advisory';
    }

    public function collect(): iterable
    {
        $installed = MonitoredSystemNpmPackage::installed()
            ->whereHas('monitoredSystem', fn ($system) => $system->where('is_active', true))
            ->get(['monitored_system_id', 'name', 'version']);

        if ($installed->isEmpty()) {
            return;
        }

        $matches = NpmAdvisoryMatch::current()->with('advisory')
            ->whereIn('package_name', $installed->pluck('name')->unique()->values())
            ->get()
            ->groupBy(fn (NpmAdvisoryMatch $match) => $match->package_name."\0".$match->version)
            ->toBase();
        $systems = MonitoredSystem::whereIn('id', $installed->pluck('monitored_system_id')->unique()->values())->get()->keyBy('id');

        foreach ($installed->groupBy('monitored_system_id') as $systemId => $packages) {
            foreach ($packages->groupBy('name') as $name => $versions) {
                $affected = $versions->filter(fn (MonitoredSystemNpmPackage $package) => $matches->has($name."\0".$package->version));

                if ($affected->isNotEmpty()) {
                    yield $this->finding($systems[$systemId], (string) $name, $affected, $matches);
                }
            }
        }
    }

    /**
     * @param  Collection<int, MonitoredSystemNpmPackage>  $affected
     * @param  Collection<array-key, EloquentCollection<int, NpmAdvisoryMatch>>  $matches
     */
    private function finding(MonitoredSystem $system, string $name, Collection $affected, Collection $matches): FindingData
    {
        $versions = $affected->pluck('version')->sort(SORT_NATURAL)->values();
        $advisories = $affected
            ->flatMap(fn (MonitoredSystemNpmPackage $package) => $matches->get($name."\0".$package->version))
            ->map(fn (NpmAdvisoryMatch $match) => $match->advisory)
            ->unique('id')
            ->sortByDesc(fn (NpmAdvisory $advisory) => $this->rank($advisory->severity))
            ->values();
        $count = $advisories->count();
        $named = $advisories->take(self::NAMED_ADVISORIES)
            ->map(fn (NpmAdvisory $advisory) => $advisory->cve ?? $advisory->advisory_id)
            ->implode(', ');

        return new FindingData(
            subject: $system,
            fingerprint: 'npm:'.(mb_strlen($name) > self::MAX_FINGERPRINT_NAME_LENGTH ? 'sha1:'.sha1($name) : $name),
            severity: $advisories->map(fn (NpmAdvisory $advisory) => $advisory->severity ?? self::UNKNOWN_SEVERITY)
                ->sortByDesc(fn (string $severity) => $this->rank($severity))->first(),
            title: "npm {$name} {$versions->implode(', ')} has {$count} known ".($count === 1 ? 'vulnerability' : 'vulnerabilities'),
            recommendation: "Update {$name} to a release no advisory affects (npm update {$name}, or the package that depends on it), rebuild and deploy. Advisories: {$named}.",
            details: [
                'package' => $name,
                'versions' => $versions->all(),
                'advisories' => $advisories->map(fn (NpmAdvisory $advisory) => [
                    'advisory_id' => $advisory->advisory_id,
                    'title' => $advisory->title,
                    'link' => $advisory->link,
                    'cve' => $advisory->cve,
                    'severity' => $advisory->severity,
                ])->all(),
            ],
        );
    }

    private function rank(?string $severity): int
    {
        $rank = array_search($severity ?? self::UNKNOWN_SEVERITY, NpmAdvisory::SEVERITIES, true);

        return $rank === false ? 0 : $rank;
    }
}
