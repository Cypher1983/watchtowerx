<?php

declare(strict_types=1);

namespace App\Services\Digest;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Services\Expiry\ExpiryCheckService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\Security\SecurityFindingAlertService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Gathers the morning digest: what went down in the last 24 hours, what is
 * still down, certificates and domains about to lapse, and cron jobs that need
 * attention, and open high and critical security findings. Only active systems
 * count for outages, expiry and cron jobs.
 *
 * @phpstan-type DownSite array{id: int, name: string, since: ?CarbonInterface, acknowledged_by: ?string}
 * @phpstan-type OutageCount array{id: int, name: string, count: int}
 * @phpstan-type Expiring array{id: int, name: string, kind: 'ssl'|'domain', days: int, expires_at: CarbonInterface}
 * @phpstan-type CronProblem array{system_id: int, system: string, name: string, problem: string}
 * @phpstan-type SecurityItem array{severity: string, title: string, subject: string, url: string}
 * @phpstan-type Security array{critical: int, high: int, new: list<SecurityItem>}
 * @phpstan-type Digest array{from: Carbon, to: Carbon, sites: int, down: list<DownSite>, outages: list<OutageCount>, outage_total: int, expiring: list<Expiring>, cron: list<CronProblem>, security: Security}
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
            'security' => $this->security($from),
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

    /**
     * How many high and critical findings are open, and those among them first
     * seen in the period, worst first. Findings of a deleted site or server are
     * left out.
     *
     * @return Security
     */
    private function security(Carbon $from): array
    {
        $counts = ['critical' => 0, 'high' => 0];
        $new = [];
        $findings = SecurityFinding::query()
            ->open()
            ->atLeast(SecurityFindingAlertService::MIN_SEVERITY)
            ->with('subject')
            ->get();

        foreach ($findings as $finding) {
            $subject = $finding->subject;

            if ($subject instanceof Server) {
                $url = route('servers.show', $subject);
            } elseif ($subject instanceof MonitoredSystem) {
                $url = route('monitored-sites.show', $subject);
            } else {
                continue;
            }

            $counts[$finding->severity] = ($counts[$finding->severity] ?? 0) + 1;

            if ($finding->first_seen_at->greaterThanOrEqualTo($from)) {
                $new[] = ['severity' => $finding->severity, 'title' => $finding->title, 'subject' => (string) $subject->name, 'url' => $url];
            }
        }

        usort($new, fn (array $a, array $b) => [SecurityFinding::rank($b['severity']), $a['subject'], $a['title']]
            <=> [SecurityFinding::rank($a['severity']), $b['subject'], $b['title']]);

        return ['critical' => $counts['critical'], 'high' => $counts['high'], 'new' => $new];
    }
}
