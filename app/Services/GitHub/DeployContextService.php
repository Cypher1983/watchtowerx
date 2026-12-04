<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use App\Models\GitHubDeploy;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Collection;

/**
 * GitHub context for the Ops Board: for each monitored system linked to a
 * repository, that repository's last deploy and default-branch CI status,
 * and whether a deploy landed shortly before the system went down.
 */
class DeployContextService
{
    /**
     * @param  array<int, int>  $systemIds
     * @return array{systems: array<int, array<string, mixed>>}
     */
    public function forSystems(array $systemIds): array
    {
        $systems = $this->linkedSystems($systemIds);

        return [
            'systems' => $systems
                ->mapWithKeys(fn (MonitoredSystem $system) => [$system->id => $this->context($system)])
                ->all(),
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
