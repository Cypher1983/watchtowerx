<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\MonitoredSystem;
use App\Services\Expiry\ExpiryCheckService;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;
use Carbon\CarbonInterface;

/**
 * Certificates and domains that expire within two weeks or have lapsed, from
 * the dates expiry:check stores. A lapsed certificate breaks every visit; a
 * lapsed domain can be registered by someone else.
 */
final class ExpirySource implements FindingSource
{
    private const SOON_DAYS = 14;

    public function __construct(private readonly ExpiryCheckService $expiry) {}

    public function name(): string
    {
        return 'expiry';
    }

    public function collect(): iterable
    {
        $systems = MonitoredSystem::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNotNull('ssl_expires_at')->orWhereNotNull('domain_expires_at'))
            ->orderBy('id')
            ->get();

        foreach ($systems as $system) {
            foreach (['ssl' => $system->ssl_expires_at, 'domain' => $system->domain_expires_at] as $kind => $expiresAt) {
                $finding = $expiresAt === null ? null : $this->finding($system, $kind, $expiresAt);

                if ($finding !== null) {
                    yield $finding;
                }
            }
        }
    }

    private function finding(MonitoredSystem $system, string $kind, CarbonInterface $expiresAt): ?FindingData
    {
        $days = $this->expiry->daysLeft($expiresAt);

        if ($days > self::SOON_DAYS) {
            return null;
        }

        $what = $kind === 'ssl' ? 'The certificate' : 'The domain';
        $date = $expiresAt->format('j M Y');

        return new FindingData(
            subject: $system,
            fingerprint: $kind,
            severity: $days < 0 ? 'critical' : 'high',
            title: match (true) {
                $days < 0 => "{$what} expired on {$date}",
                $days === 0 => "{$what} expires today",
                default => "{$what} expires in {$days} ".($days === 1 ? 'day' : 'days')." ({$date})",
            },
            recommendation: $kind === 'ssl'
                ? 'Renew the certificate and install it (check that automatic renewal is running).'
                : 'Renew the domain with its registrar, and turn on automatic renewal.',
            details: ['expires_at' => $expiresAt->toIso8601String(), 'days_left' => $days],
        );
    }
}
