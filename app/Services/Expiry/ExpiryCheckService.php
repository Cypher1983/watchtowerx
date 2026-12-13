<?php

declare(strict_types=1);

namespace App\Services\Expiry;

use App\Jobs\SendExpiryAlertJob;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\PublicAddressGuard;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Daily check of when each active site's TLS certificate and domain registration
 * expire. A warning goes out once as each threshold is crossed (30, 14 and 7 days,
 * then once more on expiry); a renewal clears the thresholds for the next cycle.
 */
class ExpiryCheckService
{
    /** Days before expiry at which a warning goes out, largest first. */
    public const THRESHOLDS = [30, 14, 7];

    /** The threshold recorded once the date has passed. */
    public const EXPIRED = 0;

    private const ERROR_LENGTH = 255;

    public function __construct(
        private readonly PublicAddressGuard $addressGuard,
        private readonly CertificateFetcher $certificates,
        private readonly DomainExpiryFetcher $domains,
    ) {}

    /**
     * @return array{sites: int, warnings: int}
     */
    public function checkAll(): array
    {
        $domainResults = [];
        $sites = 0;
        $warnings = 0;

        MonitoredSystem::where('is_active', true)->whereNotNull('url')->orderBy('id')
            ->each(function (MonitoredSystem $site) use (&$domainResults, &$sites, &$warnings): void {
                $due = $this->check($site, $domainResults);
                $sites++;

                if ($due !== []) {
                    SendExpiryAlertJob::dispatch($site, $due);
                    $warnings += count($due);
                }
            });

        return ['sites' => $sites, 'warnings' => $warnings];
    }

    /**
     * Refreshes one site's expiry fields and claims the warnings now due.
     *
     * @param  array<string, array{expires_at: Carbon|null, error: string|null}>  $domainResults  Lookups already made this run, by domain
     * @return list<array{kind: 'ssl'|'domain', name: string, days: int, expires_at: string}>
     */
    public function check(MonitoredSystem $site, array &$domainResults = []): array
    {
        $host = parse_url((string) $site->url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return [];
        }

        $due = [];

        if (strtolower((string) parse_url((string) $site->url, PHP_URL_SCHEME)) === 'https') {
            $certificate = $this->certificate((string) $site->url, $host);

            // A failed lookup keeps the date last found, so warnings still go out.
            if ($certificate['expires_at'] !== null) {
                $site->ssl_expires_at = $certificate['expires_at'];
                $site->ssl_issuer = $certificate['issuer'];
            }

            $site->ssl_error = $certificate['error'];
            $site->ssl_checked_at = now();

            if (($warning = $this->claim($site, 'ssl', $host)) !== null) {
                $due[] = $warning;
            }
        }

        $domain = $this->domains->registeredDomain($host);

        if ($domain !== null) {
            $result = $domainResults[$domain] ??= $this->domain($domain);

            if ($result['expires_at'] !== null) {
                $site->domain_expires_at = $result['expires_at'];
            }

            $site->domain_error = $result['error'];
            $site->domain_checked_at = now();

            if (($warning = $this->claim($site, 'domain', $domain)) !== null) {
                $due[] = $warning;
            }
        }

        // Quietly: these fields are not a change anyone edited.
        $site->saveQuietly();

        return $due;
    }

    /**
     * The warning threshold a date falls within: 30, 14, 7, EXPIRED, or null
     * when it is further away than the largest threshold.
     */
    public function thresholdFor(CarbonInterface $expiresAt, ?CarbonInterface $now = null): ?int
    {
        $days = $this->daysLeft($expiresAt, $now);

        if ($days < 0) {
            return self::EXPIRED;
        }

        $crossed = array_filter(self::THRESHOLDS, fn (int $threshold) => $days <= $threshold);

        return $crossed === [] ? null : min($crossed);
    }

    public function daysLeft(CarbonInterface $expiresAt, ?CarbonInterface $now = null): int
    {
        return (int) floor(($now ?? now())->diffInDays($expiresAt, false));
    }

    /**
     * Records the threshold the stored date has reached when it is lower than the
     * one last alerted, and returns the warning; null when nothing is due. A date
     * beyond every threshold (a renewal) clears the threshold.
     *
     * @param  'ssl'|'domain'  $kind
     * @return array{kind: 'ssl'|'domain', name: string, days: int, expires_at: string}|null
     */
    private function claim(MonitoredSystem $site, string $kind, string $name): ?array
    {
        $expiresAt = $site->{$kind.'_expires_at'};
        $column = $kind.'_alerted_days';

        if (! $expiresAt instanceof CarbonInterface) {
            return null;
        }

        $threshold = $this->thresholdFor($expiresAt);
        $alerted = $site->{$column};

        if ($threshold === null) {
            $site->{$column} = null;

            return null;
        }

        if ($alerted !== null && $threshold >= $alerted) {
            return null;
        }

        $site->{$column} = $threshold;

        return [
            'kind' => $kind,
            'name' => $name,
            'days' => $this->daysLeft($expiresAt),
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{expires_at: Carbon|null, issuer: string|null, error: string|null}
     */
    private function certificate(string $url, string $host): array
    {
        // Re-checked right before connecting: DNS may have changed since the site was saved.
        $addresses = $this->addressGuard->publicAddressesOfUrl($url);

        if ($addresses === []) {
            return ['expires_at' => null, 'issuer' => null, 'error' => 'The host does not resolve to a public address'];
        }

        try {
            $certificate = $this->certificates->fetch($host, $addresses[0]);
        } catch (RuntimeException $e) {
            return ['expires_at' => null, 'issuer' => null, 'error' => Str::limit($e->getMessage(), self::ERROR_LENGTH - 3)];
        }

        return [
            'expires_at' => $certificate['expires_at'],
            'issuer' => $certificate['issuer'] !== null ? Str::limit($certificate['issuer'], self::ERROR_LENGTH - 3) : null,
            'error' => null,
        ];
    }

    /**
     * @return array{expires_at: Carbon|null, error: string|null}
     */
    private function domain(string $domain): array
    {
        try {
            return ['expires_at' => $this->domains->fetch($domain), 'error' => null];
        } catch (RuntimeException $e) {
            return ['expires_at' => null, 'error' => Str::limit($e->getMessage(), self::ERROR_LENGTH - 3)];
        }
    }
}
