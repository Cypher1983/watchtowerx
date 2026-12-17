<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Carbon\CarbonInterface;

/**
 * Records the production npm packages a BeaconX agent reports under `npm`
 * (BeaconX 9.4+), as PackageSyncService does for Composer. npm installs
 * several versions of one package side by side, so a row is a name and
 * version. The agent sends the list only when package-lock.json changed or
 * once a day; other reports carry just its hash and change nothing here. Not
 * validated with the report: entries that are wrong are skipped, never the
 * beacon.
 */
class NpmPackageSyncService
{
    /** As BeaconX's NpmLock::MAX_PACKAGES; bounds the writes one beacon can cause. */
    private const MAX_PACKAGES = 2000;

    /** Mirrors BeaconX's NpmLock name check (npm's own rule, legacy capitals allowed). */
    private const NAME_PATTERN = '/^(@[a-z0-9][a-z0-9._~-]*\/)?[a-z0-9._~-][a-z0-9._~-]*$/i';

    /** A registry version, as BeaconX keeps them. */
    private const VERSION_PATTERN = '/^\d+\.\d+\.\d+[0-9A-Za-z.+-]*$/';

    private const MAX_NAME_LENGTH = 214;

    private const MAX_VERSION_LENGTH = 100;

    private const CONTENT_HASH_PATTERN = '/^[a-f0-9]{64}$/';

    /**
     * Brings the system's installed npm packages in line with a reported list:
     * a new name and version gets a row, one that is gone gets removed_at,
     * and the ones still there get last_seen_at.
     */
    public function sync(MonitoredSystem $system, mixed $npm, CarbonInterface $reportedAt): void
    {
        $packages = is_array($npm) ? ($npm['packages'] ?? null) : null;

        if (! is_array($packages) || ! array_is_list($packages)) {
            return;
        }

        $reported = $this->entries($packages);
        $unchanged = [];
        $removed = [];

        foreach ($system->npmPackages()->installed()->get() as $package) {
            $key = $this->key($package->name, $package->version);

            if (isset($reported[$key])) {
                $unchanged[] = $package->id;
                unset($reported[$key]);
            } else {
                $removed[] = $package->id;
            }
        }

        $system->npmPackages()->whereKey($unchanged)->update(['last_seen_at' => $reportedAt]);
        $system->npmPackages()->whereKey($removed)->update(['removed_at' => $reportedAt]);

        foreach ($reported as [$name, $version]) {
            $system->npmPackages()->create([
                'name' => $name,
                'version' => $version,
                'first_seen_at' => $reportedAt,
                'last_seen_at' => $reportedAt,
            ]);
        }

        $hash = $npm['content_hash'] ?? null;

        $system->update([
            'npm_content_hash' => is_string($hash) && preg_match(self::CONTENT_HASH_PATTERN, $hash) ? $hash : null,
            'npm_packages_reported_at' => $reportedAt,
        ]);
    }

    /**
     * @param  list<mixed>  $packages
     * @return array<string, array{0: string, 1: string}> [name, version] by key
     */
    private function entries(array $packages): array
    {
        $entries = [];

        foreach (array_slice($packages, 0, self::MAX_PACKAGES) as $package) {
            $name = is_array($package) ? ($package['name'] ?? null) : null;
            $version = is_array($package) ? ($package['version'] ?? null) : null;

            if (is_string($name) && strlen($name) <= self::MAX_NAME_LENGTH && preg_match(self::NAME_PATTERN, $name)
                && is_string($version) && strlen($version) <= self::MAX_VERSION_LENGTH && preg_match(self::VERSION_PATTERN, $version)) {
                $entries[$this->key($name, $version)] = [$name, $version];
            }
        }

        return $entries;
    }

    private function key(string $name, string $version): string
    {
        return "{$name}\0{$version}";
    }
}
