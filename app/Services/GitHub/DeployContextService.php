<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use App\Models\GitHubDeploy;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * GitHub context for the Ops Board: for each monitored system linked to a
 * repository, that repository's last deploy and default-branch CI status,
 * whether a deploy landed shortly before the system went down, and a timeline
 * of recent deploys and failed builds beside the outages.
 */
class DeployContextService
{
    public const TIMELINE_HOURS = 24;

    public const TIMELINE_LIMIT = 20;

    public const EVENT_DEPLOY = 'deploy';

    public const EVENT_FAILED_BUILD = 'failed_build';

    public const EVENT_OUTAGE = 'outage';

    /**
     * @param  array<int, int>  $systemIds
     * @return array{systems: array<int, array<string, mixed>>, timeline: list<array<string, mixed>>}
     */
    public function forSystems(array $systemIds): array
    {
        $systems = $this->linkedSystems($systemIds);

        return [
            'systems' => $systems
                ->mapWithKeys(fn (MonitoredSystem $system) => [$system->id => $this->context($system)])
                ->all(),
            'timeline' => $this->timeline($systems),
        ];
    }

    /**
     * @param  array<int, int>  $systemIds
     * @return Collection<int, MonitoredSystem>
     */
    private function linkedSystems(array $systemIds): Collection
    {
        if ($systemIds === []) {
            return new Collection;
        }

        return MonitoredSystem::query()
            ->whereKey($systemIds)
            ->whereNotNull('github_repository_id')
            ->with(['githubRepository' => fn ($query) => $query->with(['latestWorkflowRun', 'latestDeploy'])])
            ->get()
            ->filter(fn (MonitoredSystem $system) => $system->githubRepository !== null)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function context(MonitoredSystem $system): array
    {
        /** @var GitHubRepository $repository */
        $repository = $system->githubRepository;

        return [
            'repository' => [
                'id' => $repository->id,
                'name' => $repository->name,
                'full_name' => $repository->full_name,
                'html_url' => $repository->html_url,
            ],
            'last_deploy' => $this->deploy($repository->latestDeploy),
            'ci' => $this->run($repository->latestWorkflowRun),
            'deploy_before_outage' => $this->deployBeforeOutage($system, $repository),
        ];
    }

    /**
     * The latest deploy in the hour before a system that is down now went
     * down: the first thing to rule out.
     *
     * @return array<string, mixed>|null
     */
    private function deployBeforeOutage(MonitoredSystem $system, GitHubRepository $repository): ?array
    {
        if ($system->is_online !== false || $system->last_downtime_at === null) {
            return null;
        }

        $deploy = $repository->deploys()
            ->whereBetween('deployed_at', [
                $system->last_downtime_at->copy()->subMinutes(RepositoryOverviewService::OUTAGE_DEPLOY_WINDOW_MINUTES),
                $system->last_downtime_at,
            ])
            ->orderByDesc('deployed_at')
            ->first();

        return $deploy === null ? null : [
            'down_at' => $system->last_downtime_at->toIso8601String(),
            'minutes_before' => (int) $deploy->deployed_at->diffInMinutes($system->last_downtime_at),
            'deploy' => $this->deploy($deploy),
        ];
    }

    /**
     * Deploys and failed default-branch builds of the linked repositories, and
     * the linked systems' outages, over the last day, newest first.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array<string, mixed>>
     */
    private function timeline(Collection $systems): array
    {
        if ($systems->isEmpty()) {
            return [];
        }

        $since = now()->subHours(self::TIMELINE_HOURS);
        $deploysAndBuilds = $this->eventsFor($systems, $since);

        $outages = $systems
            ->filter(fn (MonitoredSystem $system) => $system->last_downtime_at !== null && $system->last_downtime_at->greaterThanOrEqualTo($since))
            ->map(fn (MonitoredSystem $system) => [
                'type' => self::EVENT_OUTAGE,
                'at' => $system->last_downtime_at?->toIso8601String(),
                'repository' => $system->githubRepository?->full_name,
                'title' => $system->name.' went down',
                'html_url' => null,
            ]);

        return collect([...$deploysAndBuilds, ...$outages->all()])
            ->sortByDesc('at')
            ->take(self::TIMELINE_LIMIT)
            ->values()
            ->all();
    }

    /**
     * Deploys and failed default-branch builds since $since of the repositories
     * linked to these systems, newest first, at most TIMELINE_LIMIT of each.
     *
     * @param  array<int, int>  $systemIds
     * @return list<array{type: string, at: ?string, repository: ?string, title: string, html_url: ?string}>
     */
    public function events(array $systemIds, Carbon $since): array
    {
        return $this->eventsFor($this->linkedSystems($systemIds), $since);
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array{type: string, at: ?string, repository: ?string, title: string, html_url: ?string}>
     */
    private function eventsFor(Collection $systems, Carbon $since): array
    {
        $repositories = $systems->pluck('githubRepository')->unique('id')->keyBy('id');

        if ($repositories->isEmpty()) {
            return [];
        }

        $deploys = GitHubDeploy::query()
            ->whereIn('github_repository_id', $repositories->keys())
            ->where('deployed_at', '>=', $since)
            ->orderByDesc('deployed_at')
            ->limit(self::TIMELINE_LIMIT)
            ->get()
            ->map(fn (GitHubDeploy $deploy) => [
                'type' => self::EVENT_DEPLOY,
                'at' => $deploy->deployed_at->toIso8601String(),
                'repository' => $repositories->get($deploy->github_repository_id)?->full_name,
                'title' => $deploy->name ?? substr((string) $deploy->sha, 0, 7),
                'html_url' => $deploy->html_url,
            ]);

        $builds = GitHubWorkflowRun::query()
            ->whereIn('github_repository_id', $repositories->keys())
            ->whereIn('conclusion', GitHubWorkflowRun::FAILING_CONCLUSIONS)
            ->where('run_started_at', '>=', $since)
            ->orderByDesc('run_started_at')
            ->limit(self::TIMELINE_LIMIT)
            ->get()
            ->filter(fn (GitHubWorkflowRun $run) => $run->head_branch === $repositories->get($run->github_repository_id)?->default_branch)
            ->map(fn (GitHubWorkflowRun $run) => [
                'type' => self::EVENT_FAILED_BUILD,
                'at' => $run->run_started_at?->toIso8601String(),
                'repository' => $repositories->get($run->github_repository_id)?->full_name,
                'title' => $run->workflow_name.' #'.$run->run_number,
                'html_url' => $run->html_url,
            ]);

        return [...$deploys->values()->all(), ...$builds->values()->all()];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function deploy(?GitHubDeploy $deploy): ?array
    {
        return $deploy === null ? null : [
            'name' => $deploy->name,
            'source' => $deploy->source,
            'sha' => $deploy->sha,
            'environment' => $deploy->environment,
            'html_url' => $deploy->html_url,
            'deployed_at' => $deploy->deployed_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function run(?GitHubWorkflowRun $run): ?array
    {
        return $run === null ? null : [
            'status' => $run->status,
            'conclusion' => $run->conclusion,
            'failing' => $run->isFailing(),
            'html_url' => $run->html_url,
            'started_at' => $run->run_started_at?->toIso8601String(),
        ];
    }
}
