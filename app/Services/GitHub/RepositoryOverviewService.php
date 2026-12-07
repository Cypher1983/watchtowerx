<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use App\Models\GitHubAlertSnapshot;
use App\Models\GitHubDeploy;
use App\Models\GitHubPullRequest;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the Repos page shows: whether GitHub is connected, how the last syncs
 * went, and one row per repository with its linked sites, default-branch CI,
 * last deploy, open pull requests and (for those allowed) security alert counts.
 */
class RepositoryOverviewService
{
    /** An open pull request with no activity for this long is stale. */
    public const STALE_PULL_REQUEST_DAYS = 7;

    public const FILTER_FAILING = 'failing';

    public const FILTER_CRITICAL = 'critical';

    public const FILTER_STALE = 'stale';

    public const FILTER_UNLINKED = 'unlinked';

    public const FILTERS = [self::FILTER_FAILING, self::FILTER_CRITICAL, self::FILTER_STALE, self::FILTER_UNLINKED];

    /** A deploy this soon before a linked site went down is flagged beside the outage. */
    public const OUTAGE_DEPLOY_WINDOW_MINUTES = 60;

    /** Runs and deploys listed in the slide-over. */
    private const DETAIL_LIMIT = 10;

    /** The newest alert snapshot counts if it is at most this old. */
    private const ALERT_LOOKBACK_DAYS = 7;

    public function __construct(
        private readonly GitHubClient $github,
        private readonly GitHubSyncService $sync,
    ) {}

    /**
     * The tiles always count every active repository; the filters narrow only the table.
     *
     * @param  array{filter?: ?string, site?: int|string|null, q?: ?string, archived?: bool|string|null}  $filters
     * @return array<string, mixed>
     */
    public function overview(bool $canViewSecurity, array $filters = []): array
    {
        $security = $canViewSecurity && $this->securityGranted();
        $rows = $this->rows($security);
        $active = array_values(array_filter($rows, fn (array $row) => ! $row['archived']));

        return [
            'connected' => $this->github->isConfigured(),
            'enabled' => $this->github->isEnabled(),
            'organisation' => app_config('github_organisation'),
            'sync' => [
                ...$this->sync->status(),
                'rate_limited_until' => $this->github->rateLimitedUntil()?->toIso8601String(),
            ],
            'security' => $security,
            'summary' => $this->summary($active, $security),
            'repositories' => $this->filter($rows, $filters, $security),
            'sites' => MonitoredSystem::query()
                ->whereNotNull('github_repository_id')
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (MonitoredSystem $site) => ['id' => $site->id, 'name' => $site->name])
                ->all(),
            'filters' => [
                'filter' => $filters['filter'] ?? null,
                'site' => isset($filters['site']) ? (int) $filters['site'] : null,
                'q' => $filters['q'] ?? null,
                'archived' => filter_var($filters['archived'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ],
        ];
    }

    /**
     * Archived repositories are hidden unless asked for. The critical filter
     * matches nothing for people who can't see security counts.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function filter(array $rows, array $filters, bool $security): array
    {
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $site = isset($filters['site']) ? (int) $filters['site'] : null;
        $archived = filter_var($filters['archived'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return array_values(array_filter($rows, fn (array $row): bool => ($archived || ! $row['archived'])
            && ($search === '' || str_contains(mb_strtolower($row['full_name']), $search))
            && ($site === null || in_array($site, array_column($row['sites'], 'id'), true))
            && match ($filters['filter'] ?? null) {
                self::FILTER_FAILING => $row['ci']['failing'] ?? false,
                self::FILTER_CRITICAL => $security && ($row['security']['critical'] ?? 0) > 0,
                self::FILTER_STALE => $row['pull_requests']['stale'] > 0,
                self::FILTER_UNLINKED => $row['sites'] === [],
                default => true,
            }));
    }

    /**
     * Everything the slide-over shows for one repository.
     *
     * @return array<string, mixed>
     */
    public function detail(GitHubRepository $repository, bool $canViewSecurity): array
    {
        $security = $canViewSecurity && $this->securityGranted();
        $runs = $repository->workflowRuns()->orderByDesc('run_started_at')->orderByDesc('id')->limit(self::DETAIL_LIMIT)->get();
        $sites = $repository->monitoredSystems()->orderBy('name')->get();

        return [
            'id' => $repository->id,
            'name' => $repository->name,
            'full_name' => $repository->full_name,
            'html_url' => $repository->html_url,
            'visibility' => $repository->visibility,
            'archived' => $repository->archived,
            'default_branch' => $repository->default_branch,
            'deploy_signal' => $repository->deploy_signal,
            'pushed_at' => $repository->pushed_at?->toIso8601String(),
            'synced_at' => $repository->synced_at?->toIso8601String(),
            'sites' => $sites->map(fn (MonitoredSystem $site) => $this->site($site))->values()->all(),
            'outages' => $this->deploysBeforeOutages($repository, $sites),
            'ci' => $this->run($runs->first()),
            'failing_since' => $this->failingSince($runs),
            'runs' => $runs->map(fn (GitHubWorkflowRun $run) => $this->run($run))->all(),
            'deploys' => $repository->deploys()
                ->orderByDesc('deployed_at')
                ->limit(self::DETAIL_LIMIT)
                ->get()
                ->map(fn (GitHubDeploy $deploy) => $this->deploy($deploy))
                ->all(),
            'pull_requests' => $repository->pullRequests()
                ->open()
                ->orderBy('opened_at')
                ->get()
                ->map(fn (GitHubPullRequest $pullRequest) => [
                    'number' => $pullRequest->number,
                    'title' => $pullRequest->title,
                    'author' => $pullRequest->author,
                    'draft' => $pullRequest->draft,
                    'review_state' => $pullRequest->review_state,
                    'html_url' => $pullRequest->html_url,
                    'opened_at' => $pullRequest->opened_at->toIso8601String(),
                    'stale' => $pullRequest->github_updated_at->lt(now()->subDays(self::STALE_PULL_REQUEST_DAYS)),
                ])
                ->all(),
            ...($security ? ['security' => $this->alertsByTool($repository)] : []),
        ];
    }

    /**
     * For each linked site that is down now: the newest deploy in the hour
     * before it went down, if any.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return list<array<string, mixed>>
     */
    private function deploysBeforeOutages(GitHubRepository $repository, Collection $sites): array
    {
        $outages = [];

        foreach ($sites as $site) {
            if ($site->is_online !== false || $site->last_downtime_at === null) {
                continue;
            }

            $deploy = $repository->deploys()
                ->whereBetween('deployed_at', [$site->last_downtime_at->copy()->subMinutes(self::OUTAGE_DEPLOY_WINDOW_MINUTES), $site->last_downtime_at])
                ->orderByDesc('deployed_at')
                ->first();

            if ($deploy !== null) {
                $outages[] = [
                    'site' => $site->name,
                    'down_at' => $site->last_downtime_at->toIso8601String(),
                    'minutes_before' => (int) $deploy->deployed_at->diffInMinutes($site->last_downtime_at),
                    'deploy' => $this->deploy($deploy),
                ];
            }
        }

        return $outages;
    }

    /**
     * When the current run of failures on the default branch began.
     *
     * @param  Collection<int, GitHubWorkflowRun>  $runs  newest first
     */
    private function failingSince(Collection $runs): ?string
    {
        $since = null;

        foreach ($runs as $run) {
            if (! $run->isFailing()) {
                break;
            }

            $since = $run->run_started_at;
        }

        return $since?->toIso8601String();
    }

    /**
     * The newest snapshot per tool: counts only, details stay in GitHub.
     *
     * @return array<string, array<string, mixed>>
     */
    private function alertsByTool(GitHubRepository $repository): array
    {
        return $repository->alertSnapshots()
            ->where('captured_on', '>=', today()->subDays(self::ALERT_LOOKBACK_DAYS))
            ->orderBy('captured_on')
            ->get()
            ->keyBy('tool')
            ->map(fn (GitHubAlertSnapshot $snapshot) => [
                'critical' => $snapshot->critical,
                'high' => $snapshot->high,
                'medium' => $snapshot->medium,
                'low' => $snapshot->low,
                'captured_on' => $snapshot->captured_on->toDateString(),
            ])
            ->all();
    }

    /**
     * Security counts show only when the GitHub App may read at least one of
     * the alert tools; otherwise the column is left out rather than shown empty.
     */
    private function securityGranted(): bool
    {
        $permissions = app_config('github_permissions') ?? [];

        return isset($permissions[GitHubSyncService::PERMISSION_DEPENDABOT_ALERTS])
            || isset($permissions[GitHubSyncService::PERMISSION_CODE_SCANNING_ALERTS]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(bool $security): array
    {
        $repositories = GitHubRepository::query()
            ->with([
                'latestWorkflowRun',
                'latestDeploy',
                'monitoredSystems' => fn ($query) => $query->orderBy('name'),
            ])
            ->withCount([
                'pullRequests as open_pull_requests' => fn (Builder $query) => $query->whereNull('closed_at'),
                'pullRequests as stale_pull_requests' => fn (Builder $query) => $query->whereNull('closed_at')
                    ->where('github_updated_at', '<', now()->subDays(self::STALE_PULL_REQUEST_DAYS)),
            ])
            ->withMin(['pullRequests as oldest_pull_request_at' => fn (Builder $query) => $query->whereNull('closed_at')], 'opened_at')
            ->orderBy('archived')
            ->orderBy('name')
            ->get();

        $alerts = $security ? $this->alertCounts($repositories->modelKeys()) : [];

        return $repositories->map(fn (GitHubRepository $repository): array => [
            'id' => $repository->id,
            'name' => $repository->name,
            'full_name' => $repository->full_name,
            'html_url' => $repository->html_url,
            'visibility' => $repository->visibility,
            'archived' => $repository->archived,
            'default_branch' => $repository->default_branch,
            'pushed_at' => $repository->pushed_at?->toIso8601String(),
            'sites' => $repository->monitoredSystems->map(fn (MonitoredSystem $site) => $this->site($site))->values()->all(),
            'ci' => $this->run($repository->latestWorkflowRun),
            'last_deploy' => $this->deploy($repository->latestDeploy),
            'pull_requests' => [
                'open' => (int) $repository->getAttribute('open_pull_requests'),
                'stale' => (int) $repository->getAttribute('stale_pull_requests'),
                'oldest_opened_at' => $this->iso($repository->getAttribute('oldest_pull_request_at')),
            ],
            ...($security ? ['security' => $alerts[$repository->id] ?? null] : []),
        ])->values()->all();
    }

    /**
     * Open alerts per repository, from the newest snapshot of each tool.
     *
     * @param  array<int, int>  $repositoryIds
     * @return array<int, array<string, int>>
     */
    private function alertCounts(array $repositoryIds): array
    {
        return GitHubAlertSnapshot::query()
            ->whereIn('github_repository_id', $repositoryIds)
            ->where('captured_on', '>=', today()->subDays(self::ALERT_LOOKBACK_DAYS))
            ->orderBy('captured_on')
            ->get()
            ->groupBy(fn (GitHubAlertSnapshot $snapshot) => $snapshot->github_repository_id.'|'.$snapshot->tool)
            ->map(fn (Collection $snapshots) => $snapshots->last())
            ->groupBy('github_repository_id')
            ->map(fn (Collection $snapshots) => collect(GitHubAlertSnapshot::SEVERITIES)
                ->mapWithKeys(fn (string $severity) => [$severity => (int) $snapshots->sum($severity)])
                ->all())
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int|null>
     */
    private function summary(array $rows, bool $security): array
    {
        $rows = collect($rows);

        return [
            'repositories' => $rows->count(),
            'failing_builds' => $rows->filter(fn (array $row) => $row['ci']['failing'] ?? false)->count(),
            'critical_alerts' => $security ? (int) $rows->sum(fn (array $row) => $row['security']['critical'] ?? 0) : null,
            'open_pull_requests' => (int) $rows->sum(fn (array $row) => $row['pull_requests']['open']),
            'stale_pull_requests' => $rows->filter(fn (array $row) => $row['pull_requests']['stale'] > 0)->count(),
            'deploys_this_week' => GitHubDeploy::query()
                ->whereHas('repository', fn (Builder $query) => $query->where('archived', false))
                ->where('deployed_at', '>=', now()->startOfWeek())
                ->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function site(MonitoredSystem $site): array
    {
        return [
            'id' => $site->id,
            'name' => $site->name,
            'state' => match (true) {
                ! $site->is_active => 'paused',
                $site->is_online === false => 'down',
                default => 'up',
            },
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function run(?GitHubWorkflowRun $run): ?array
    {
        if ($run === null) {
            return null;
        }

        return [
            'workflow' => $run->workflow_name,
            'number' => $run->run_number,
            'title' => $run->display_title,
            'status' => $run->status,
            'conclusion' => $run->conclusion,
            'failing' => $run->isFailing(),
            'html_url' => $run->html_url,
            'started_at' => $run->run_started_at?->toIso8601String(),
            'completed_at' => $run->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function deploy(?GitHubDeploy $deploy): ?array
    {
        if ($deploy === null) {
            return null;
        }

        return [
            'name' => $deploy->name,
            'source' => $deploy->source,
            'ref' => $deploy->ref,
            'sha' => $deploy->sha,
            'environment' => $deploy->environment,
            'actor' => $deploy->actor,
            'html_url' => $deploy->html_url,
            'deployed_at' => $deploy->deployed_at->toIso8601String(),
        ];
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toIso8601String();
    }
}
