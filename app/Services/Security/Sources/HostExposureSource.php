<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * What a host opens to the network, from BeaconX 9.4+ (security.listening_ports,
 * and security.ssh where WATCHTOWER_CHECK_SSH is on): database, cache and
 * other service ports listening on a public address, and SSH accepting root
 * or password logins. These belong to the site's server when it has one, so
 * sites sharing a server raise each finding once.
 */
final class HostExposureSource implements FindingSource
{
    /** Ports that should never face the internet, by service; the Docker API hands over the host. */
    private const SERVICE_PORTS = [
        2375 => ['Docker API', 'critical'],
        3306 => ['MySQL/MariaDB', 'high'],
        5432 => ['PostgreSQL', 'high'],
        1433 => ['SQL Server', 'high'],
        6379 => ['Redis', 'high'],
        11211 => ['Memcached', 'high'],
        27017 => ['MongoDB', 'high'],
        9200 => ['Elasticsearch', 'high'],
    ];

    /** Bound to every address, which includes the public ones. */
    private const ANY_ADDRESSES = ['0.0.0.0', '::'];

    public function __construct(private readonly AgentFacts $facts) {}

    public function name(): string
    {
        return 'host_exposure';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $security = $this->facts->latest($system)['security'] ?? [];
            $host = $system->server ?? $system;

            yield from $this->portFindings($host, is_array($security['listening_ports'] ?? null) ? $security['listening_ports'] : []);
            yield from $this->sshFindings($host, is_array($security['ssh'] ?? null) ? $security['ssh'] : []);
        }
    }

    /**
     * @param  array<mixed>  $ports
     * @return list<FindingData>
     */
    private function portFindings(MonitoredSystem|Server $host, array $ports): array
    {
        $public = [];

        foreach ($ports as $socket) {
            $port = is_array($socket) && is_int($socket['port'] ?? null) ? $socket['port'] : null;
            $address = is_array($socket) && is_string($socket['address'] ?? null) ? $socket['address'] : null;

            if ($port !== null && $address !== null && isset(self::SERVICE_PORTS[$port]) && $this->isPublic($address)) {
                $public[$port][] = $address;
            }
        }

        ksort($public);
        $findings = [];

        foreach ($public as $port => $addresses) {
            [$service, $severity] = self::SERVICE_PORTS[$port];

            $findings[] = new FindingData(
                subject: $host,
                fingerprint: "port:{$port}",
                severity: $severity,
                title: "{$service} listens on a public address (port {$port})",
                recommendation: "Bind {$service} to 127.0.0.1 or a private network, or block port {$port} in the firewall; check it is not reachable from outside.",
                details: ['port' => $port, 'addresses' => $addresses],
            );
        }

        return $findings;
    }

    /**
     * @param  array<string, mixed>  $ssh
     * @return list<FindingData>
     */
    private function sshFindings(MonitoredSystem|Server $host, array $ssh): array
    {
        $findings = [];
        $port = is_int($ssh['port'] ?? null) ? $ssh['port'] : null;

        if (($ssh['permit_root_login'] ?? null) === 'yes') {
            $findings[] = new FindingData(
                subject: $host,
                fingerprint: 'ssh:root_login',
                severity: 'high',
                title: 'SSH lets root log in with a password',
                recommendation: 'Set PermitRootLogin no (or prohibit-password for key-only root) in sshd_config and reload sshd.',
                details: ['port' => $port],
            );
        }

        if (($ssh['password_authentication'] ?? null) === true) {
            $findings[] = new FindingData(
                subject: $host,
                fingerprint: 'ssh:passwords',
                severity: 'medium',
                title: 'SSH accepts password logins',
                recommendation: 'Use SSH keys and set PasswordAuthentication no in sshd_config; passwords invite brute-force attempts.',
                details: ['port' => $port],
            );
        }

        return $findings;
    }

    /** Every-address binds and public addresses; private, loopback and link-local ones are not. */
    private function isPublic(string $address): bool
    {
        if (in_array($address, self::ANY_ADDRESSES, true)) {
            return true;
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
