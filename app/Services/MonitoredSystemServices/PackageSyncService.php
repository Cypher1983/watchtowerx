<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Carbon\CarbonInterface;

/**
 * Records the Composer packages a BeaconX agent reports under `composer`
 * (BeaconX 9.3+). The agent sends the list only when composer.lock changed
 * or once a day; other reports carry just its content hash and change
 * nothing here. Not validated with the report: entries that are wrong are
 * skipped, never the beacon.
 */
class PackageSyncService
{
    /** As BeaconX's ComposerLock::MAX_PACKAGES; bounds the writes one beacon can cause. */
    private const MAX_PACKAGES = 1000;

    /** Mirrors BeaconX's ComposerLock name check (Composer's own vendor/package rule). */
    private const NAME_PATTERN = '/^[a-z0-9]([_.-]?[a-z0-9]+)*\/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$/';

    private const MAX_NAME_LENGTH = 200;

    private const MAX_VERSION_LENGTH = 100;

    private const CONTENT_HASH_PATTERN = '/^[a-f0-9]{32}$/';

    /**
     * Brings the system's installed packages in line with a reported list:
     * a new or changed version gets a row, one that is gone gets removed_at,
     * and the ones still there get last_seen_at.
     */
    public function sync(MonitoredSystem $system, mixed $composer, CarbonInterface $reportedAt): void
    {
        $packages = is_array($composer) ? ($composer['packages'] ?? null) : null;

        if (! is_array($packages) || ! array_is_list($packages)) {
            return;
        }

        $reported = $this->entries($packages);
        $installed = $system->packages()->installed()->get()->keyBy('name');

        $unchanged = [];
        $removed = [];

        foreach ($installed as $name => $package) {
            if (($reported[$name] ?? null) === $package->version) {
                $unchanged[] = $package->id;
                unset($reported[$name]);
            } else {
                $removed[] = $package->id;
            }
        }

        $system->packages()->whereKey($unchanged)->update(['last_seen_at' => $reportedAt]);
        $system->packages()->whereKey($removed)->update(['removed_at' => $reportedAt]);

        foreach ($reported as $name => $version) {
            $system->packages()->create([
                'name' => $name,
                'version' => $version,
                'first_seen_at' => $reportedAt,
                'last_seen_at' => $reportedAt,
            ]);
        }

        $hash = $composer['content_hash'] ?? null;

        $system->update([
            'composer_content_hash' => is_string($hash) && preg_match(self::CONTENT_HASH_PATTERN, $hash) ? $hash : null,
            'packages_reported_at' => $reportedAt,
        ]);
    }

    /**
     * @param  list<mixed>  $packages
     * @return array<string, string> version by package name
     */
    private function entries(array $packages): array
    {
        $entries = [];

        foreach (array_slice($packages, 0, self::MAX_PACKAGES) as $package) {
            $name = is_array($package) ? ($package['name'] ?? null) : null;
            $version = is_array($package) ? ($package['version'] ?? null) : null;

            if (is_string($name) && strlen($name) <= self::MAX_NAME_LENGTH && preg_match(self::NAME_PATTERN, $name)
                && is_string($version) && $version !== '' && strlen($version) <= self::MAX_VERSION_LENGTH) {
                $entries[$name] = $version;
            }
        }

        return $entries;
    }
}
