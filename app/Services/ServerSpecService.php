<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use App\Models\Server;
use App\Services\Releases\VersionStatusService;
use Illuminate\Support\Collection;

/**
 * The specs and tech stack a server's BeaconX agents report (9.2+), as values
 * for the server's own fields. A field is suggested only when every reporting
 * site agrees on it; otherwise its values are listed for the user to decide.
 */
class ServerSpecService
{
    /** The server fields BeaconX can fill in. web_server stays manual: the agent cannot see it. */
    public const FIELDS = ['cpu_cores', 'ram_gb', 'disk_gb', 'os', 'os_version', 'php_version', 'database'];

    /** A report older than this no longer speaks for the server. */
    private const REPORT_MAX_AGE_DAYS = 7;

    /** Recent snapshots searched for one that reports the host. */
    private const SNAPSHOTS_SEARCHED = 5;

    /** As the server's text columns allow (ServerRequest). */
    private const MAX_TEXT_LENGTH = 100;

    private const MB_PER_GB = 1024;

    /** How each database driver is named in the server's database field. */
    private const DATABASE_NAMES = ['mysql' => 'MySQL', 'pgsql' => 'PostgreSQL', 'sqlsrv' => 'SQL Server', 'sqlite' => 'SQLite'];

    public function __construct(private readonly VersionStatusService $versions) {}

    /**
     * Per field with at least one report: the agreed value (null when the sites
     * disagree), every distinct value, whether it differs from the stored one,
     * and for the OS version and database how the agreed version rates.
     *
     * @return array<string, array{reported: int|string|null, values: list<int|string>, differs: bool, rating: array<string, mixed>|null}>
     */
    public function reportedSpecs(Server $server): array
    {
        $reports = $this->reportingSystems($server)
            ->map(fn (MonitoredSystem $system) => $this->latestFacts($system))
            ->filter()
            ->map(fn (array $facts) => $this->fieldsFrom($facts));

        $specs = [];

        foreach (self::FIELDS as $field) {
            $values = $reports->pluck($field)->filter(fn ($value) => $value !== null)->unique()->values()->all();

            if ($values === []) {
                continue;
            }

            $reported = count($values) === 1 ? $values[0] : null;

            $specs[$field] = [
                'reported' => $reported,
                'values' => $values,
                'differs' => $reported !== null && (string) $server->getAttribute($field) !== (string) $reported,
                'rating' => null,
            ];
        }

        foreach ($this->ratingsOf($specs) as $field => $rating) {
            $specs[$field]['rating'] = $rating;
        }

        return $specs;
    }

    /**
     * The host's pending OS updates and reboot (BeaconX 9.3+), from the site
     * that reported them last: every site on the server sees the same host.
     * Null when no recent report has them.
     *
     * @return array{reboot_required: ?bool, pending: ?int, security: ?int, checked_at: ?string, reported_at: string, system: string}|null
     */
    public function reportedOsUpdates(Server $server): ?array
    {
        return $this->reportedOsUpdatesForServers([$server->id])[$server->id] ?? null;
    }

    /**
     * reportedOsUpdates() for many servers at once, with one query for the
     * recent snapshots of all their reporting sites. Each site counts with its
     * newest snapshot; each server takes the newest of those that reports
     * updates. Servers without one are left out.
     *
     * @param  list<int>  $serverIds
     * @return array<int, array{reboot_required: ?bool, pending: ?int, security: ?int, checked_at: ?string, reported_at: string, system: string}>
     */
    public function reportedOsUpdatesForServers(array $serverIds): array
    {
        if ($serverIds === []) {
            return [];
        }

        $systems = MonitoredSystem::whereIn('server_id', $serverIds)
            ->where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->get(['id', 'server_id', 'name'])
            ->keyBy('id');

        if ($systems->isEmpty()) {
            return [];
        }

        // Newest first, so the first one with updates for a server is the server's newest report.
        $newestPerSite = $this->newestSnapshots($systems->keys()->all());

        $result = [];

        foreach ($newestPerSite as $snapshot) {
            $updates = $snapshot->facts['os_updates'] ?? null;
            $system = $systems->get($snapshot->monitored_system_id);

            if (is_array($updates) && ! isset($result[$system->server_id])) {
                $result[$system->server_id] = $this->osUpdatesFrom($updates, $snapshot, $system->name);
            }
        }

        return $result;
    }

    /**
     * Each site's own pending OS updates and reboot, from its newest report
     * within the last week, whatever server it is on (or none). Sites without
     * one are left out.
     *
     * @param  list<int>  $systemIds
     * @return array<int, array{reboot_required: ?bool, pending: ?int, security: ?int, checked_at: ?string, reported_at: string, system: string}>
     */
    public function reportedOsUpdatesForSystems(array $systemIds): array
    {
        if ($systemIds === []) {
            return [];
        }

        $systems = MonitoredSystem::whereKey($systemIds)->get(['id', 'name'])->keyBy('id');
        $result = [];

        foreach ($this->newestSnapshots($systems->keys()->all()) as $snapshot) {
            $updates = $snapshot->facts['os_updates'] ?? null;

            if (is_array($updates)) {
                $result[$snapshot->monitored_system_id] = $this->osUpdatesFrom($updates, $snapshot, $systems[$snapshot->monitored_system_id]->name);
            }
        }

        return $result;
    }

    /**
     * Each site's newest agent snapshot within the last week, newest first.
     *
     * @param  list<int>  $systemIds
     * @return Collection<int, MonitoredSystemAgentSnapshot>
     */
    private function newestSnapshots(array $systemIds): Collection
    {
        return MonitoredSystemAgentSnapshot::whereIn('monitored_system_id', $systemIds)
            ->where('last_seen_at', '>=', now()->subDays(self::REPORT_MAX_AGE_DAYS))
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get(['id', 'monitored_system_id', 'facts', 'last_seen_at'])
            ->unique('monitored_system_id')
            ->values();
    }

    /**
     * One report's updates; stored without nulls (HealthLogPayloadSplitter), so each is optional.
     *
     * @param  array<string, mixed>  $updates
     * @return array{reboot_required: ?bool, pending: ?int, security: ?int, checked_at: ?string, reported_at: string, system: string}
     */
    private function osUpdatesFrom(array $updates, MonitoredSystemAgentSnapshot $snapshot, string $system): array
    {
        return [
            'reboot_required' => is_bool($updates['reboot_required'] ?? null) ? $updates['reboot_required'] : null,
            'pending' => is_int($updates['pending'] ?? null) ? $updates['pending'] : null,
            'security' => is_int($updates['security'] ?? null) ? $updates['security'] : null,
            'checked_at' => is_string($updates['checked_at'] ?? null) ? $updates['checked_at'] : null,
            'reported_at' => $snapshot->last_seen_at->toIso8601String(),
            'system' => $system,
        ];
    }

    /**
     * How the agreed OS version and database server rate against their release
     * lines, by field; a field the sites disagree on is left out.
     *
     * @param  array<string, array{reported: int|string|null, values: list<int|string>, differs: bool, rating: array<string, mixed>|null}>  $specs
     * @return array<string, array<string, mixed>|null>
     */
    private function ratingsOf(array $specs): array
    {
        $ratings = [];

        $os = $specs['os']['reported'] ?? null;
        $osVersion = $specs['os_version']['reported'] ?? null;
        if (is_string($os) && is_string($osVersion)) {
            $ratings['os_version'] = $this->versions->rateOs($os, $osVersion);
        }

        // "MariaDB 10.6.28", "SQL Server 16.0.4135.4": the product name, then its version.
        $database = $specs['database']['reported'] ?? null;
        if (is_string($database) && preg_match('/^(.+) (\S+)$/', $database, $parts) === 1) {
            $driver = $parts[1] === 'MariaDB' ? 'mariadb' : array_search($parts[1], self::DATABASE_NAMES, true);
            $ratings['database'] = is_string($driver) ? $this->versions->rateDatabase($driver, $parts[2]) : null;
        }

        return $ratings;
    }

    /**
     * Copies the chosen fields' reported values to the server. Values are worked
     * out again here, never taken from the request; a field the sites disagree
     * on, or that no agent reports, is skipped.
     *
     * @param  list<string>  $fields
     * @return list<string> the fields that were applied
     */
    public function applyReported(Server $server, array $fields): array
    {
        $values = collect($this->reportedSpecs($server))
            ->only(array_intersect($fields, self::FIELDS))
            ->filter(fn (array $spec) => $spec['reported'] !== null)
            ->map(fn (array $spec) => $spec['reported']);

        if ($values->isNotEmpty()) {
            $server->update($values->all());
        }

        return $values->keys()->all();
    }

    /**
     * @return Collection<int, MonitoredSystem>
     */
    private function reportingSystems(Server $server): Collection
    {
        return $server->monitoredSystems()
            ->where('is_active', true)
            ->where('enable_beaconx_monitoring', true)
            ->get();
    }

    /**
     * The newest recent snapshot that reports the host or runtime, or null.
     *
     * @return array<string, mixed>|null
     */
    private function latestFacts(MonitoredSystem $system): ?array
    {
        $snapshot = $system->agentSnapshots()
            ->where('last_seen_at', '>=', now()->subDays(self::REPORT_MAX_AGE_DAYS))
            ->latest('last_seen_at')
            ->limit(self::SNAPSHOTS_SEARCHED)
            ->get()
            ->first(fn (MonitoredSystemAgentSnapshot $snapshot) => ! empty($snapshot->facts['host']) || ! empty($snapshot->facts['runtime']));

        return $snapshot?->facts;
    }

    /**
     * One site's facts as server field values.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, int|string|null>
     */
    private function fieldsFrom(array $facts): array
    {
        $host = is_array($facts['host'] ?? null) ? $facts['host'] : [];
        $runtime = is_array($facts['runtime'] ?? null) ? $facts['runtime'] : [];

        return [
            'cpu_cores' => $this->positiveInt($host['cpu_cores'] ?? null),
            // MemTotal is under the installed RAM (the kernel keeps some back): a 16 GB
            // machine reports 15.3–15.9 GB, so round up to the plan's figure.
            'ram_gb' => $this->positiveInt(is_numeric($host['ram_total_mb'] ?? null) ? ceil($host['ram_total_mb'] / self::MB_PER_GB) : null),
            'disk_gb' => $this->positiveInt(is_numeric($host['disk_total_gb'] ?? null) ? round((float) $host['disk_total_gb']) : null),
            'os' => $this->text($runtime['os_name'] ?? null),
            'os_version' => $this->text($runtime['os_version'] ?? null),
            'php_version' => $this->text($runtime['php'] ?? null),
            'database' => $this->database($facts['database']['driver'] ?? null, $facts['database']['server_version'] ?? null),
        ];
    }

    /**
     * "MariaDB 10.6.28" from "10.6.28-MariaDB-log" (or the old "5.5.5-10.6.28-MariaDB"),
     * "MySQL 8.0.40", "PostgreSQL 16.4": the product and its version number.
     */
    private function database(mixed $driver, mixed $version): ?string
    {
        if (! is_string($version) || ! is_string($driver)) {
            return null;
        }

        $isMariaDb = stripos($version, 'mariadb') !== false;
        $version = preg_replace('/^5\.5\.5-/', '', trim($version));

        if (preg_match('/^\d+(?:\.\d+)*/', $version, $number) !== 1) {
            return null;
        }

        $name = $isMariaDb ? 'MariaDB' : (self::DATABASE_NAMES[$driver] ?? null);

        return $name === null ? null : $this->text("{$name} {$number[0]}");
    }

    private function positiveInt(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        return $text !== '' && strlen($text) <= self::MAX_TEXT_LENGTH ? $text : null;
    }
}
