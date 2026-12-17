<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * Files BeaconX 9.4+ reports as giving an application's secrets away
 * (security.exposed_files): a .env every user on the server can read, and
 * risky files directly in public/, which anyone can download. One finding per
 * file, as severe as what it may hold.
 */
final class ExposedFilesSource implements FindingSource
{
    /** Secrets, source code or the whole database: critical. */
    private const CRITICAL_NAMES = ['.git', '.svn', '.hg', '.ssh', '.htpasswd', 'auth.json'];

    private const CRITICAL_SUFFIXES = ['.sql', '.sql.gz', '.sqlite'];

    /** Server details, a database tool, or a copy of the site: high. */
    private const HIGH_NAMES = ['phpinfo.php', 'info.php', 'adminer.php'];

    private const HIGH_SUFFIXES = ['.zip', '.tar', '.tar.gz', '.tgz', '.rar', '.7z', '.bak', '.old', '.orig', '.swp'];

    /** security_findings.fingerprint holds 191 characters; longer names are hashed. */
    private const MAX_NAME_IN_FINGERPRINT = 180;

    public function __construct(private readonly AgentFacts $facts) {}

    public function name(): string
    {
        return 'exposed_files';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $exposed = $this->facts->latest($system)['security']['exposed_files'] ?? null;

            if (! is_array($exposed)) {
                continue;
            }

            if (($exposed['env_world_readable'] ?? null) === true) {
                yield new FindingData(
                    subject: $system,
                    fingerprint: 'env:world_readable',
                    severity: 'high',
                    title: 'Every user on the server can read the .env file',
                    recommendation: 'Run chmod 640 .env (owner and the web server\'s group only): it holds the app key, database and mail passwords.',
                    details: ['mode' => is_string($exposed['env_mode'] ?? null) ? $exposed['env_mode'] : null],
                );
            }

            foreach (is_array($exposed['public_files'] ?? null) ? $exposed['public_files'] : [] as $file) {
                if (is_string($file) && $file !== '') {
                    yield $this->publicFile($system, $file);
                }
            }
        }
    }

    private function publicFile(MonitoredSystem $system, string $file): FindingData
    {
        $severity = $this->severity(strtolower($file));

        return new FindingData(
            subject: $system,
            fingerprint: 'public:'.(strlen($file) <= self::MAX_NAME_IN_FINGERPRINT ? $file : 'sha1:'.sha1($file)),
            severity: $severity,
            title: "public/{$file} can be downloaded by anyone",
            recommendation: "Remove {$file} from public/ (keep backups and dumps outside the web root), or deny it in the web server.",
            details: ['file' => $file],
        );
    }

    private function severity(string $file): string
    {
        if (str_starts_with($file, '.env') || in_array($file, self::CRITICAL_NAMES, true) || $this->endsWithAny($file, self::CRITICAL_SUFFIXES)) {
            return 'critical';
        }

        if (in_array($file, self::HIGH_NAMES, true) || $this->endsWithAny($file, self::HIGH_SUFFIXES)) {
            return 'high';
        }

        // composer.json/.lock, error_log, logs: they map the app and its versions
        return 'medium';
    }

    /**
     * @param  list<string>  $suffixes
     */
    private function endsWithAny(string $file, array $suffixes): bool
    {
        foreach ($suffixes as $suffix) {
            if (str_ends_with($file, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
