<?php

declare(strict_types=1);

namespace App\Services\Releases;

/**
 * Which endoflife.date product (as EndOfLifeSyncService::PRODUCTS names it) a
 * reported OS, database or cache server is, or null when it is none we sync.
 */
final class ProductNames
{
    /** Distribution name (os-release NAME) fragment => product, most specific first. */
    private const OS_NAMES = [
        'centos stream' => 'centos-stream',
        'centos' => 'centos',
        'ubuntu' => 'ubuntu',
        'debian' => 'debian',
        'almalinux' => 'almalinux',
        'rocky' => 'rocky-linux',
        'red hat' => 'rhel',
        'alpine' => 'alpine-linux',
        'amazon linux' => 'amazon-linux',
    ];

    /** Laravel database driver => product; MariaDB is told apart by its version string. */
    private const DATABASE_DRIVERS = [
        'mysql' => 'mysql',
        'mariadb' => 'mariadb',
        'pgsql' => 'postgresql',
        'sqlsrv' => 'mssqlserver',
    ];

    public static function forOs(?string $name): ?string
    {
        $name = strtolower(trim((string) $name));

        foreach (self::OS_NAMES as $fragment => $product) {
            if ($name !== '' && str_contains($name, $fragment)) {
                return $product;
            }
        }

        return null;
    }

    public static function forDatabase(?string $driver, ?string $version): ?string
    {
        if ($version !== null && stripos($version, 'mariadb') !== false) {
            return 'mariadb';
        }

        return self::DATABASE_DRIVERS[(string) $driver] ?? null;
    }

    /** Valkey reports redis_version for compatibility, so it rates as Redis. */
    public static function forCache(?string $driver): ?string
    {
        return $driver === 'redis' ? 'redis' : null;
    }
}
