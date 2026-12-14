<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Services\Packages\VulnerablePackageService;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * One finding per installed Composer package that a known advisory affects,
 * as severe as its worst advisory.
 */
final class VulnerablePackagesSource implements FindingSource
{
    /** An advisory Packagist gives no severity for still counts. */
    private const UNKNOWN_SEVERITY = 'medium';

    /** Advisories named in a recommendation; the rest are in the details. */
    private const NAMED_ADVISORIES = 3;

    public function __construct(private readonly VulnerablePackageService $packages) {}

    public function name(): string
    {
        return 'composer_advisory';
    }

    public function collect(): iterable
    {
        $systems = MonitoredSystem::query()->where('is_active', true)->get()->keyBy('id');
        $vulnerable = $this->packages->forSystems($systems->keys()->all());

        foreach ($vulnerable as $systemId => $packages) {
            foreach ($packages as $package) {
                yield $this->finding($systems[$systemId], $package);
            }
        }
    }

    /**
     * @param  array{name: string, version: string, severity: ?string, advisories: list<array{advisory_id: string, title: string, link: ?string, cve: ?string, severity: ?string}>}  $package
     */
    private function finding(MonitoredSystem $system, array $package): FindingData
    {
        $count = count($package['advisories']);
        $named = collect($package['advisories'])
            ->take(self::NAMED_ADVISORIES)
            ->map(fn (array $advisory) => $advisory['cve'] ?? $advisory['advisory_id'])
            ->implode(', ');

        return new FindingData(
            subject: $system,
            fingerprint: 'composer:'.$package['name'],
            severity: $package['severity'] ?? self::UNKNOWN_SEVERITY,
            title: "{$package['name']} {$package['version']} has {$count} known ".($count === 1 ? 'vulnerability' : 'vulnerabilities'),
            recommendation: "Update {$package['name']} to a release no advisory affects (composer update {$package['name']}), then deploy. Advisories: {$named}.",
            details: ['package' => $package['name'], 'version' => $package['version'], 'advisories' => $package['advisories']],
        );
    }
}
