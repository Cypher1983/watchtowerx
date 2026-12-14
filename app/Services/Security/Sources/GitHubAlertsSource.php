<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\GitHubAlertSnapshot;
use App\Models\MonitoredSystem;
use App\Services\GitHub\GitHubClient;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * Open critical and high Dependabot and code scanning alerts on the GitHub
 * repository a site is linked to, from the newest daily snapshot of each tool
 * (github:sync). Nothing while the GitHub integration is off, so its findings
 * resolve rather than go stale.
 */
final class GitHubAlertsSource implements FindingSource
{
    /** Snapshots older than this are from a repository no longer synced. */
    private const LOOKBACK_DAYS = 7;

    private const TOOLS = [
        GitHubAlertSnapshot::TOOL_DEPENDABOT => ['label' => 'Dependabot', 'path' => 'security/dependabot'],
        GitHubAlertSnapshot::TOOL_CODE_SCANNING => ['label' => 'Code scanning', 'path' => 'security/code-scanning'],
    ];

    public function __construct(private readonly GitHubClient $github) {}

    public function name(): string
    {
        return 'github_alerts';
    }

    public function collect(): iterable
    {
        if (! $this->github->isEnabled()) {
            return;
        }

        $systems = MonitoredSystem::query()
            ->where('is_active', true)
            ->whereNotNull('github_repository_id')
            ->whereHas('githubRepository', fn ($query) => $query->where('archived', false))
            ->with('githubRepository')
            ->orderBy('id')
            ->get();

        $snapshots = $this->newestSnapshots($systems->pluck('github_repository_id')->unique()->values()->all());

        foreach ($systems as $system) {
            foreach ($snapshots[$system->github_repository_id] ?? [] as $snapshot) {
                $finding = $this->finding($system, $snapshot);

                if ($finding !== null) {
                    yield $finding;
                }
            }
        }
    }

    /**
     * @param  list<int>  $repositoryIds
     * @return array<int, array<string, GitHubAlertSnapshot>> repository id => tool => its newest snapshot
     */
    private function newestSnapshots(array $repositoryIds): array
    {
        $newest = [];
        $snapshots = GitHubAlertSnapshot::query()
            ->whereIn('github_repository_id', $repositoryIds)
            ->whereIn('tool', array_keys(self::TOOLS))
            ->where('captured_on', '>=', today()->subDays(self::LOOKBACK_DAYS))
            ->orderBy('captured_on')
            ->orderBy('id')
            ->get();

        foreach ($snapshots as $snapshot) {
            $newest[$snapshot->github_repository_id][$snapshot->tool] = $snapshot;
        }

        return $newest;
    }

    private function finding(MonitoredSystem $system, GitHubAlertSnapshot $snapshot): ?FindingData
    {
        if ($snapshot->critical + $snapshot->high === 0) {
            return null;
        }

        $tool = self::TOOLS[$snapshot->tool];
        $repository = $system->githubRepository;
        $counts = array_filter([
            'critical' => $snapshot->critical,
            'high' => $snapshot->high,
        ]);
        $summary = collect($counts)->map(fn (int $count, string $severity) => "{$count} {$severity}")->implode(' and ');
        $link = rtrim($repository->html_url, '/').'/'.$tool['path'];

        return new FindingData(
            subject: $system,
            fingerprint: 'github:'.$snapshot->tool,
            severity: $snapshot->critical > 0 ? 'critical' : 'high',
            title: "{$tool['label']} reports {$summary} ".($snapshot->critical + $snapshot->high === 1 ? 'alert' : 'alerts')." in {$repository->full_name}",
            recommendation: "Review them in the repository's Security tab ({$link}), merge the fixes and deploy.",
            details: [
                'repository' => $repository->full_name,
                'tool' => $snapshot->tool,
                'critical' => $snapshot->critical,
                'high' => $snapshot->high,
                'medium' => $snapshot->medium,
                'low' => $snapshot->low,
                'captured_on' => $snapshot->captured_on->toDateString(),
                'link' => $link,
            ],
        );
    }
}
