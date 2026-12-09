<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemCronJobEvent;
use App\Models\MonitoredSystemStatusLog;
use App\Services\GitHub\DeployContextService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The Ops Board's timeline: what happened to the systems linked to Resolv
 * over the last day, from both sides. WatchTowerX gives outages, recoveries,
 * beacon silences and cron job problems; Resolv gives ticket events; GitHub gives deploys and
 * failed builds (only for people who may see repositories). Newest first,
 * cached briefly like the rest of the board.
 */
class OpsBoardTimelineService
{
    public const HOURS = 24;

    public const LIMIT = 40;

    public const SOURCE_WATCHTOWERX = 'watchtowerx';

    public const SOURCE_RESOLV = 'resolv';

    public const SOURCE_GITHUB = 'github';

    private const CACHE_SECONDS = 30;

    private const CACHE_KEY = 'ops_board:timeline:';

    private const TICKET_EVENTS_LIMIT = 100;

    /** Resolv event types whose "to" is the ticket's priority. */
    private const TICKET_PRIORITY_TYPES = ['opened', 'priority'];

    private const SECONDS_PER_MINUTE = 60;

    private const MINUTES_PER_HOUR = 60;

    public function __construct(
        private readonly ResolvClient $resolv,
        private readonly DeployContextService $deploys,
    ) {}

    /**
     * tickets_error is null when Resolv's events are in, else why they are not.
     *
     * @return array{events: list<array<string, mixed>>, tickets_error: ?string}
     */
    public function timeline(bool $withRepositories): array
    {
        return Cache::remember(
            self::CACHE_KEY.($withRepositories ? 'repos' : 'plain'),
            self::CACHE_SECONDS,
            fn (): array => $this->build($withRepositories),
        );
    }

    /**
     * @return array{events: list<array<string, mixed>>, tickets_error: ?string}
     */
    private function build(bool $withRepositories): array
    {
        $since = now()->subHours(self::HOURS);
        $systems = MonitoredSystem::query()
            ->where('is_active', true)
            ->whereNotNull('resolv_application_slug')
            ->get(['id', 'name', 'resolv_application_slug', 'env_type']);

        [$tickets, $ticketsError] = $this->ticketEvents($systems, $since);

        $events = collect([
            ...$this->httpEvents($systems, $since),
            ...$this->beaconEvents($systems, $since),
            ...$this->cronEvents($systems, $since),
            ...$tickets,
            ...($withRepositories ? $this->githubEvents($systems, $since) : []),
        ])
            // By the moment, not the string: Resolv may answer in another timezone.
            ->sortByDesc(fn (array $event): int => Carbon::parse($event['at'])->getTimestamp())
            ->take(self::LIMIT)
            ->values()
            ->all();

        return ['events' => $events, 'tickets_error' => $ticketsError];
    }

    /**
     * HTTP outages and recoveries: each Up -> Down and Down -> Up between two
     * checks in the window (the same transitions the outage counts use).
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array<string, mixed>>
     */
    private function httpEvents(Collection $systems, Carbon $since): array
    {
        if ($systems->isEmpty()) {
            return [];
        }

        $names = $systems->pluck('name', 'id');
        $environments = $systems->pluck('env_type', 'id');
        $events = [];
        $previous = [];
        $downAt = [];

        $checks = MonitoredSystemStatusLog::query()
            ->whereIn('monitored_system_id', $systems->modelKeys())
            ->where('source', 'http')
            ->where('checked_at', '>=', $since)
            ->orderBy('monitored_system_id')
            ->orderBy('checked_at')
            ->get(['monitored_system_id', 'status', 'checked_at']);

        foreach ($checks as $check) {
            $id = $check->monitored_system_id;
            $was = $previous[$id] ?? null;
            $previous[$id] = $check->status;

            if ($was === 'Up' && $check->status === 'Down') {
                $downAt[$id] = $check->checked_at;
                $events[] = $this->event('outage', $check->checked_at, "{$names[$id]} went down", 'HTTP check failed', self::SOURCE_WATCHTOWERX, environment: $environments[$id]);
            } elseif ($was === 'Down' && $check->status === 'Up') {
                $events[] = $this->event(
                    'recovered',
                    $check->checked_at,
                    isset($downAt[$id])
                        ? "{$names[$id]} recovered after {$this->duration($downAt[$id], $check->checked_at)}"
                        : "{$names[$id]} recovered",
                    'HTTP check passed',
                    self::SOURCE_WATCHTOWERX,
                    environment: $environments[$id],
                );
                unset($downAt[$id]);
            }
        }

        return $events;
    }

    /**
     * Confirmed beacon silences that started or ended in the window.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array<string, mixed>>
     */
    private function beaconEvents(Collection $systems, Carbon $since): array
    {
        if ($systems->isEmpty()) {
            return [];
        }

        $names = $systems->pluck('name', 'id');
        $environments = $systems->pluck('env_type', 'id');
        $events = [];

        $silences = MonitoredSystemBeaconError::confirmedSilences()
            ->whereIn('monitored_system_id', $systems->modelKeys())
            ->where(fn ($query) => $query->where('occurred_at', '>=', $since)->orWhere('resolved_at', '>=', $since))
            ->get(['monitored_system_id', 'occurred_at', 'resolved_at']);

        foreach ($silences as $silence) {
            $name = $names[$silence->monitored_system_id];

            if ($silence->occurred_at->greaterThanOrEqualTo($since)) {
                $events[] = $this->event('beacon_silent', $silence->occurred_at, "{$name} beacon went silent", 'BeaconX', self::SOURCE_WATCHTOWERX, environment: $environments[$silence->monitored_system_id]);
            }

            if ($silence->resolved_at !== null && $silence->resolved_at->greaterThanOrEqualTo($since)) {
                $events[] = $this->event(
                    'beacon_back',
                    $silence->resolved_at,
                    "{$name} beacon back after {$this->duration($silence->occurred_at, $silence->resolved_at)}",
                    'BeaconX',
                    self::SOURCE_WATCHTOWERX,
                    environment: $environments[$silence->monitored_system_id],
                );
            }
        }

        return $events;
    }

    /**
     * Cron jobs that failed, were interrupted or missed their schedule, and
     * those that recovered, as the cron job alerts claimed them.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array<string, mixed>>
     */
    private function cronEvents(Collection $systems, Carbon $since): array
    {
        if ($systems->isEmpty()) {
            return [];
        }

        $names = $systems->pluck('name', 'id');
        $environments = $systems->pluck('env_type', 'id');

        return MonitoredSystemCronJobEvent::query()
            ->whereIn('monitored_system_id', $systems->modelKeys())
            ->where('occurred_at', '>=', $since)
            ->get(['monitored_system_id', 'job_name', 'type', 'detail', 'occurred_at'])
            ->map(fn (MonitoredSystemCronJobEvent $event) => $event->type === 'recovered'
                ? $this->event('cron_recovered', $event->occurred_at, "{$names[$event->monitored_system_id]}: {$event->job_name} recovered", 'beaconx-cron', self::SOURCE_WATCHTOWERX, environment: $environments[$event->monitored_system_id])
                : $this->event('cron_failed', $event->occurred_at, "{$names[$event->monitored_system_id]}: {$event->job_name} {$event->detail}", 'beaconx-cron', self::SOURCE_WATCHTOWERX, environment: $environments[$event->monitored_system_id]))
            ->values()
            ->all();
    }

    /**
     * Resolv's ticket events on the linked applications. A Resolv without the
     * endpoint, a key without the scope or Resolv being down leaves them out
     * and says why; the rest of the timeline still shows.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function ticketEvents(Collection $systems, Carbon $since): array
    {
        if (! $this->resolv->isEnabled() || $systems->isEmpty()) {
            return [[], null];
        }

        $response = $this->resolv->ticketActivity([
            'since' => $since->toIso8601String(),
            'application' => $systems->pluck('resolv_application_slug')->unique()->implode(','),
            'limit' => self::TICKET_EVENTS_LIMIT,
        ]);

        if (! $response->ok || ! is_array($response->data())) {
            return [[], $response->error ?? 'Resolv did not return ticket events.'];
        }

        // The environment of the system an application belongs to.
        $environments = $systems->pluck('env_type', 'resolv_application_slug');

        $events = collect($response->data())
            ->filter(fn ($row) => is_array($row) && isset($row['type'], $row['at'], $row['reference_id']))
            ->map(fn (array $row) => $this->event(
                'ticket_'.$row['type'],
                Carbon::parse($row['at']),
                $this->ticketTitle($row),
                trim('Resolv · '.($row['application']['name'] ?? '').($row['actor'] ? ' · by '.$row['actor'] : ''), ' ·'),
                self::SOURCE_RESOLV,
                $row['url'] ?? null,
                in_array($row['type'], self::TICKET_PRIORITY_TYPES, true) ? ($row['to'] ?? null) : null,
                $environments[$row['application']['slug'] ?? ''] ?? null,
            ))
            ->values()
            ->all();

        return [$events, null];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function ticketTitle(array $row): string
    {
        $reference = $row['reference_id'];

        return match ($row['type']) {
            'opened' => "{$reference} opened: {$row['subject']}",
            'assigned' => "{$reference} assigned to {$row['to']}",
            'unassigned' => "{$reference} unassigned",
            'status' => in_array($row['from'], ['resolved', 'closed'], true) && $row['to'] === 'open'
                ? "{$reference} reopened"
                : "{$reference} {$row['to']}",
            'priority' => "{$reference} priority {$row['from']} → {$row['to']}",
            default => "{$reference} updated",
        };
    }

    /**
     * Deploys and failed builds, as the GitHub context gives them. The event's
     * label says what happened, so the title is only what shipped or failed;
     * the detail says where it went.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array<string, mixed>>
     */
    private function githubEvents(Collection $systems, Carbon $since): array
    {
        return array_map(fn (array $row) => $this->event(
            $row['type'],
            Carbon::parse($row['at']),
            $row['title'],
            $this->githubDetail($row),
            self::SOURCE_GITHUB,
            $row['html_url'],
        ), array_values(array_filter($this->deploys->events($systems->modelKeys(), $since), fn (array $row) => $row['at'] !== null)));
    }

    /**
     * "owner/repo · into main · by someone": where it went ("into main",
     * "to production", "on main") and who did it, each when known.
     *
     * @param  array<string, mixed>  $row
     */
    private function githubDetail(array $row): string
    {
        $where = match ($row['type']) {
            DeployContextService::EVENT_MERGE => 'into',
            DeployContextService::EVENT_DEPLOY => 'to',
            DeployContextService::EVENT_FAILED_BUILD => 'on',
            default => null,
        };

        return implode(' · ', array_filter([
            (string) $row['repository'],
            $where !== null && filled($row['target']) ? "{$where} {$row['target']}" : null,
            filled($row['actor']) ? "by {$row['actor']}" : null,
        ]));
    }

    /**
     * priority is a ticket's priority on its opened and priority events (so
     * the TV board can tell an urgent ticket from a routine one), else null.
     * environment is the system's (Production, Staging, Development), null
     * when the event concerns no one system (deploys).
     *
     * @return array{type: string, at: string, title: string, detail: string, source: string, url: ?string, priority: ?string, environment: ?string}
     */
    private function event(string $type, CarbonInterface $at, string $title, string $detail, string $source, ?string $url = null, ?string $priority = null, ?string $environment = null): array
    {
        return [
            'type' => $type,
            'at' => $at->toIso8601String(),
            'title' => $title,
            'detail' => $detail,
            'source' => $source,
            'url' => $url,
            'priority' => $priority,
            'environment' => $environment,
        ];
    }

    /**
     * "6m" or "2h 5m" between two times.
     */
    private function duration(CarbonInterface $from, CarbonInterface $to): string
    {
        $minutes = max(1, intdiv((int) $from->diffInSeconds($to, true), self::SECONDS_PER_MINUTE));

        if ($minutes < self::MINUTES_PER_HOUR) {
            return "{$minutes}m";
        }

        $rest = $minutes % self::MINUTES_PER_HOUR;

        return intdiv($minutes, self::MINUTES_PER_HOUR).'h'.($rest ? " {$rest}m" : '');
    }
}
