<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\ProductRelease;
use App\Services\Releases\VersionStatusService;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * A site whose BeaconX agent is behind the latest release, so it misses the
 * newer checks (OS updates, packages) the other sources read.
 */
final class BeaconXVersionSource implements FindingSource
{
    public function __construct(
        private readonly AgentFacts $facts,
        private readonly VersionStatusService $versions,
    ) {}

    public function name(): string
    {
        return 'beaconx_version';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $version = $this->facts->latest($system)['beaconx_version'] ?? null;

            if (! is_string($version) || $version === '') {
                continue;
            }

            $rating = $this->versions->rate(ProductRelease::PRODUCT_BEACONX, $version);
            $latest = $rating['latest'] ?? null;

            if ($latest === null || ! in_array($rating['status'] ?? null, [VersionStatusService::STATUS_OUTDATED, VersionStatusService::STATUS_EOL], true)) {
                continue;
            }

            yield new FindingData(
                subject: $system,
                fingerprint: 'beaconx',
                severity: $rating['status'] === VersionStatusService::STATUS_EOL ? 'medium' : 'low',
                title: "BeaconX {$version} is behind {$latest}",
                recommendation: 'Update the agent (composer update watchtowerx/beaconx) and deploy, so the site reports the newer security checks.',
                details: ['version' => $version, ...$rating],
            );
        }
    }
}
