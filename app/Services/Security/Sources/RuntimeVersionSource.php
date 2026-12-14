<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Models\ProductRelease;
use App\Models\Server;
use App\Services\Releases\ProductNames;
use App\Services\Releases\VersionStatusService;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;
use Illuminate\Support\Carbon;

/**
 * PHP, Laravel, the database and cache servers and the OS, as BeaconX reports
 * them, against their release lines: end of life, security fixes only, end of
 * life coming soon, or behind the latest release. The OS is the server's when
 * the site has one.
 */
final class RuntimeVersionSource implements FindingSource
{
    private const DATABASE_LABELS = ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'postgresql' => 'PostgreSQL', 'mssqlserver' => 'SQL Server'];

    private const CACHE_LABELS = ['redis' => 'Redis'];

    public function __construct(
        private readonly AgentFacts $facts,
        private readonly VersionStatusService $versions,
    ) {}

    public function name(): string
    {
        return 'runtime_version';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $facts = $this->facts->latest($system);

            if ($facts === null) {
                continue;
            }

            $runtime = $this->section($facts, 'runtime');
            $database = $this->section($facts, 'database');
            $cache = $this->section($facts, 'cache');
            $databaseVersion = $this->text($database['server_version'] ?? null);
            $databaseProduct = ProductNames::forDatabase($this->text($database['driver'] ?? null), $databaseVersion);
            $cacheProduct = ProductNames::forCache($this->text($cache['driver'] ?? null));
            $osName = $this->text($runtime['os_name'] ?? null);

            $checks = [
                ['php', 'PHP', $this->text($runtime['php'] ?? null), fn (?string $v) => $this->versions->rate(ProductRelease::PRODUCT_PHP, $v), $system],
                ['laravel', 'Laravel', $this->text($runtime['laravel'] ?? null), fn (?string $v) => $this->versions->rate(ProductRelease::PRODUCT_LARAVEL, $v), $system],
                ['database', self::DATABASE_LABELS[$databaseProduct] ?? 'The database server', $databaseVersion, fn (?string $v) => $this->versions->rateDatabase($database['driver'] ?? null, $v), $system],
                ['cache', self::CACHE_LABELS[$cacheProduct] ?? 'The cache server', $this->text($cache['server_version'] ?? null), fn (?string $v) => $this->versions->rateCache($cache['driver'] ?? null, $v), $system],
                ['os', $osName ?? 'The OS', $this->text($runtime['os_version'] ?? null), fn (?string $v) => $this->versions->rateOs($osName, $v), $system->server ?? $system],
            ];

            foreach ($checks as [$fingerprint, $label, $version, $rate, $subject]) {
                $finding = $version === null ? null : $this->finding($subject, $fingerprint, $label, $version, $rate($version));

                if ($finding !== null) {
                    yield $finding;
                }
            }
        }
    }

    /**
     * @param  array{status: string, latest: ?string, support_ends_on: ?string, eol_on: ?string, eol_soon: bool}|null  $rating
     */
    private function finding(MonitoredSystem|Server $subject, string $fingerprint, string $label, string $version, ?array $rating): ?FindingData
    {
        if ($rating === null) {
            return null;
        }

        $eolOn = $rating['eol_on'] !== null ? Carbon::parse($rating['eol_on'])->format('j M Y') : null;
        $latest = $rating['latest'];

        [$severity, $title, $recommendation] = match (true) {
            $rating['status'] === VersionStatusService::STATUS_EOL => [
                'high',
                "{$label} {$version} is end of life".($eolOn !== null ? " since {$eolOn}" : ''),
                "Upgrade to a supported {$label} release line; this one gets no security fixes.",
            ],
            $rating['status'] === VersionStatusService::STATUS_SECURITY_ONLY => [
                'medium',
                "{$label} {$version} gets security fixes only".($eolOn !== null ? ", until {$eolOn}" : ''),
                "Plan the upgrade to a newer {$label} release line before its security support ends.",
            ],
            $rating['eol_soon'] && $eolOn !== null => [
                'medium',
                "{$label} {$version} reaches end of life on {$eolOn}",
                "Plan the upgrade to a newer {$label} release line before {$eolOn}.",
            ],
            $rating['status'] === VersionStatusService::STATUS_OUTDATED && $latest !== null => [
                'low',
                "{$label} {$version} is behind {$latest}",
                "Update {$label} to {$latest}, the latest release of its line; patch releases carry security fixes.",
            ],
            default => [null, null, null],
        };

        if ($severity === null) {
            return null;
        }

        return new FindingData($subject, $fingerprint, $severity, $title, $recommendation, ['version' => $version, ...$rating]);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function section(array $facts, string $key): array
    {
        return is_array($facts[$key] ?? null) ? $facts[$key] : [];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
