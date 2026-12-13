<?php

declare(strict_types=1);

namespace App\Services\Digest;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Services\Expiry\ExpiryCheckService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Gathers the morning digest: what went down in the last 24 hours, what is
 * still down, certificates and domains about to lapse, and cron jobs that need
 * attention. Only active systems count.
 *
 * @phpstan-type DownSite array{id: int, name: string, since: ?CarbonInterface, acknowledged_by: ?string}
 * @phpstan-type OutageCount array{id: int, name: string, count: int}
 * @phpstan-type Expiring array{id: int, name: string, kind: 'ssl'|'domain', days: int, expires_at: CarbonInterface}
 * @phpstan-type CronProblem array{system_id: int, system: string, name: string, problem: string}
 * @phpstan-type Digest array{from: Carbon, to: Carbon, sites: int, down: list<DownSite>, outages: list<OutageCount>, outage_total: int, expiring: list<Expiring>, cron: list<CronProblem>}
 */
class DailyDigestService
{
    private const PERIOD_HOURS = 24;

    /** Certificates and domains expiring within this many days are listed. */
    private const EXPIRY_WINDOW_DAYS = 30;

    public function __construct(
        private readonly IncidentCountingService $incidents,
        private readonly ExpiryCheckService $expiry,
    ) {}

    /**
     * @return Digest
     */
    public function build(): array
    {
        $to = now();
        $from = $to->copy()->subHours(self::PERIOD_HOURS);
        $sites = MonitoredSystem::query()->where('is_active', true)->orderBy('name')->get();
        $outages = $this->outages($sites->pluck('name', 'id')->all(), $from, $to);

        return [
            'from' => $from,
            'to' => $to,
            'sites' => $sites->count(),
            'down' => $this->down(),
            'outages' => $outages,
            'outage_total' => array_sum(array_column($outages, 'count')),
            'expiring' => $this->expiring($sites->all(), $to),
            'cron' => $this->cronProblems(),
        ];
    }

    /**
     * Sites down now, longest first.
     *
     * @return list<DownSite>
     */
    private function down(): array
    {
        $down = MonitoredSystem::query()
            ->downNow()
            ->with('outageAcknowledgedBy:id,name')
            ->get()
            ->map(fn (MonitoredSystem $site) => [
                'id' => $site->id,
                'name' => (string) $site->name,
                'since' => $site->last_downtime_at,
                'acknowledged_by' => $site->isOutageAcknowledged() ? $site->outageAcknowledgedBy?->name : null,
            ])
            ->all();

        // Unknown start last, then the oldest outage first.
        usort($down, fn (array $a, array $b) => [$a['since'] === null, $a['since']?->getTimestamp(), $a['name']]
            <=> [$b['since'] === null, $b['since']?->getTimestamp(), $b['name']]);

        return $down;
    }

    /**
     * Outages that started in the period, per site, most first.
     *
     * @param  array<int, string>  $names  site names by id
     * @return list<OutageCount>
     */
    private function outages(array $names, Carbon $from, Carbon $to): array
    {
        $counts = collect($this->incidents->countOutagesForSystemsBulk(array_keys($names), $from, $to))
            ->filter(fn (array $count) => $count['total'] > 0)
            ->map(fn (array $count, int $id) => ['id' => $id, 'name' => $names[$id], 'count' => $count['total']])
            ->values()
            ->all();

        usort($counts, fn (array $a, array $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $counts;
    }

    /**
     * Certificates and domain registrations that lapse within the window, or
     * have lapsed, soonest first.
     *
     * @param  list<MonitoredSystem>  $sites
     * @return list<Expiring>
     */
    private function expiring(array $sites, Carbon $now): array
    {
        $expiring = [];

        foreach ($sites as $site) {
            foreach (['ssl' => $site->ssl_expires_at, 'domain' => $site->domain_expires_at] as $kind => $expiresAt) {
                if ($expiresAt === null) {
                    continue;
                }

                $days = $this->expiry->daysLeft($expiresAt, $now);

                if ($days <= self::EXPIRY_WINDOW_DAYS) {
                    $expiring[] = ['id' => $site->id, 'name' => (string) $site->name, 'kind' => $kind, 'days' => $days, 'expires_at' => $expiresAt];
                }
            }
        }

        usort($expiring, fn (array $a, array $b) => [$a['days'], $a['name']] <=> [$b['days'], $b['name']]);

        return $expiring;
    }

    /**
     * Cron jobs that failed, were interrupted or are overdue, on active systems.
     *
     * @return list<CronProblem>
     */
    private function cronProblems(): array
    {
        $jobs = MonitoredSystemCronJob::query()
            ->withProblem()
            ->whereHas('monitoredSystem', fn (Builder $query) => $query->where('is_active', true))
            ->with('monitoredSystem:id,name')
            ->get()
            ->map(fn (MonitoredSystemCronJob $job) => [
                'system_id' => (int) $job->monitored_system_id,
                'system' => (string) $job->monitoredSystem?->name,
                'name' => (string) $job->name,
                'problem' => (string) $job->problem(),
            ])
            ->all();

        usort($jobs, fn (array $a, array $b) => [$a['system'], $a['name']] <=> [$b['system'], $b['name']]);

        return $jobs;
    }
}
