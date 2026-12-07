<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use App\Models\GitHubAlertSnapshot;
use App\Models\GitHubDeploy;
use App\Models\GitHubPullRequest;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Services\SystemServices\ConfigService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Refreshes everything WatchTowerX keeps from GitHub: the repositories the app
 * can see, then for each active one its default-branch runs, pull requests,
 * deploys and (hourly) open security alert counts. Rows are inserted or
 * updated, never pruned; a repository gone from GitHub is soft-deleted.
 */
class GitHubSyncService
{
    public const STATUS_CACHE_KEY = 'github:sync_status';

    /** Security alerts are recounted at most this often. */
    private const SECURITY_REFRESH_MINUTES = 60;

    /** Lists read once per run: the most recent page is enough between runs. */
    private const RECENT_PAGES = 1;

    /** Alert lists are read in full to count them, up to this many pages. */
    private const ALERT_PAGES = 10;

    private const TITLE_LENGTH = 255;

    /**
     * Commits looked up per repository per run to title deployments that
     * have no description; the rest wait for the next run.
     */
    private const DEPLOYMENT_COMMIT_LOOKUPS = 20;

    private const SHORT_SHA_LENGTH = 7;

    /** GitHub App permission names, as the installation reports them. */
    public const PERMISSION_ACTIONS = 'actions';

    public const PERMISSION_PULL_REQUESTS = 'pull_requests';

    public const PERMISSION_DEPLOYMENTS = 'deployments';

    public const PERMISSION_CONTENTS = 'contents';

    public const PERMISSION_DEPENDABOT_ALERTS = 'vulnerability_alerts';

    public const PERMISSION_CODE_SCANNING_ALERTS = 'security_events';

    /** @var array<string, string> what the installation grants, for the current run */
    private array $permissions = [];

    public function __construct(private readonly GitHubClient $github) {}

    public function sync(): GitHubSyncResult
    {
        if (! $this->github->isEnabled()) {
            return GitHubSyncResult::skipped('GitHub sync is off or not configured.');
        }

        $this->recordAttempt();

        try {
            $this->loadPermissions();
            $repositories = $this->syncRepositories();
            $active = $repositories->reject(fn (GitHubRepository $repository) => $repository->archived)->values();

            foreach ($active as $index => $repository) {
                $this->syncRepository($repository);
                $this->recordProgress($index + 1, $active->count());
            }
        } catch (GitHubSyncAborted $e) {
            $this->recordFailure($e->getMessage());

            return GitHubSyncResult::failed($e->getMessage());
        }

        $this->recordSuccess($repositories->count());

        return new GitHubSyncResult(true, $repositories->count());
    }

    /**
     * Where the last runs got to: when one last succeeded, how many failed
     * since, why, and how far the current run is.
     *
     * @return array{last_attempt_at: ?string, last_success_at: ?string, consecutive_failures: int, error: ?string, progress: ?array{done: int, total: int}}
     */
    public function status(): array
    {
        return array_merge([
            'last_attempt_at' => null,
            'last_success_at' => null,
            'consecutive_failures' => 0,
            'error' => null,
            'progress' => null,
        ], Cache::get(self::STATUS_CACHE_KEY, []));
    }

    /**
     * The permissions the installation grants, read with each new token and
     * saved for Settings. Whatever is missing is skipped, not treated as a failure.
     */
    private function loadPermissions(): void
    {
        $permissions = $this->github->permissions();

        if ($permissions instanceof GitHubResponse) {
            throw GitHubSyncAborted::from($permissions);
        }

        $this->permissions = $permissions;

        // MySQL keeps JSON keys in its own order, so compare without it.
        $saved = app_config('github_permissions') ?? [];
        ksort($saved);
        ksort($permissions);

        if ($saved !== $permissions) {
            ConfigService::set('github_permissions', $permissions);
        }
    }

    private function can(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    /**
     * @return Collection<int, GitHubRepository>
     */
    private function syncRepositories(): Collection
    {
        $response = $this->github->paginate('/installation/repositories', [], 'repositories');

        if ($response->notModified) {
            return GitHubRepository::query()->orderBy('full_name')->get();
        }

        $this->guard($response);

        $seen = [];

        foreach ($response->body as $item) {
            $repository = GitHubRepository::withTrashed()->firstOrNew(['github_id' => $item['id']]);
            $repository->fill([
                'name' => $item['name'],
                'full_name' => $item['full_name'],
                'html_url' => $item['html_url'],
                'visibility' => $item['visibility'] ?? ($item['private'] ? 'private' : 'public'),
                'default_branch' => $item['default_branch'] ?? 'main',
                'archived' => (bool) ($item['archived'] ?? false),
                'pushed_at' => $this->time($item['pushed_at'] ?? null),
            ]);
            $repository->deleted_at = null;
            $repository->save();

            $seen[] = $item['id'];
        }

        // Gone from GitHub, or no longer shared with the app: hidden, history kept.
        GitHubRepository::query()->whereNotIn('github_id', $seen)->get()->each->delete();

        return GitHubRepository::query()->orderBy('full_name')->get();
    }

    private function syncRepository(GitHubRepository $repository): void
    {
        $this->syncWorkflowRuns($repository);
        $this->syncPullRequests($repository);
        $this->syncDeploys($repository);
        $this->syncSecurityAlerts($repository);

        $repository->forceFill(['synced_at' => now()])->save();
    }

    private function syncWorkflowRuns(GitHubRepository $repository): void
    {
        if (! $this->can(self::PERMISSION_ACTIONS)) {
            return;
        }

        $response = $this->github->paginate("/repos/{$repository->full_name}/actions/runs", [
            'branch' => $repository->default_branch,
        ], 'workflow_runs', self::RECENT_PAGES);

        if (! $this->usable($response, $repository, 'workflow runs')) {
            return;
        }

        foreach ($response->body as $run) {
            GitHubWorkflowRun::query()->updateOrCreate(['run_id' => $run['id']], [
                'github_repository_id' => $repository->id,
                'workflow_name' => Str::limit((string) ($run['name'] ?? 'Workflow'), self::TITLE_LENGTH, ''),
                'run_number' => $run['run_number'],
                'display_title' => isset($run['display_title']) ? Str::limit($run['display_title'], self::TITLE_LENGTH, '') : null,
                'head_branch' => $run['head_branch'] ?? $repository->default_branch,
                'head_sha' => $run['head_sha'],
                'event' => $run['event'],
                'actor' => $run['triggering_actor']['login'] ?? $run['actor']['login'] ?? null,
                'status' => $run['status'],
                'conclusion' => $run['conclusion'] ?? null,
                'html_url' => $run['html_url'],
                'run_started_at' => $this->time($run['run_started_at'] ?? $run['created_at'] ?? null),
                'completed_at' => ($run['status'] ?? null) === GitHubWorkflowRun::STATUS_COMPLETED ? $this->time($run['updated_at'] ?? null) : null,
            ]);
        }
    }

    /**
     * The most recently updated pull requests, open or closed, so one that
     * closed since the last run gets its closed date. Review state is read
     * only for open pull requests that changed.
     */
    private function syncPullRequests(GitHubRepository $repository): void
    {
        if (! $this->can(self::PERMISSION_PULL_REQUESTS)) {
            return;
        }

        $response = $this->github->paginate("/repos/{$repository->full_name}/pulls", [
            'state' => 'all',
            'sort' => 'updated',
            'direction' => 'desc',
        ], null, self::RECENT_PAGES);

        if (! $this->usable($response, $repository, 'pull requests')) {
            return;
        }

        foreach ($response->body as $item) {
            $pullRequest = GitHubPullRequest::query()->firstOrNew(['github_id' => $item['id']]);
            $updatedAt = $this->time($item['updated_at']);

            if ($pullRequest->exists && $pullRequest->github_updated_at->equalTo($updatedAt)) {
                continue;
            }

            $open = ($item['state'] ?? null) === 'open';

            $pullRequest->fill([
                'github_repository_id' => $repository->id,
                'number' => $item['number'],
                'title' => Str::limit((string) $item['title'], self::TITLE_LENGTH, ''),
                'author' => $item['user']['login'] ?? null,
                'html_url' => $item['html_url'],
                'draft' => (bool) ($item['draft'] ?? false),
                'review_state' => $open ? $this->reviewState($repository, $item) : $pullRequest->review_state,
                'opened_at' => $this->time($item['created_at']),
                'github_updated_at' => $updatedAt,
                'closed_at' => $this->time($item['closed_at'] ?? null),
                'merged_at' => $this->time($item['merged_at'] ?? null),
            ])->save();
        }
    }

    /**
     * Each reviewer's latest verdict counts: any "changes requested" wins over
     * approvals; with no verdict yet, a requested reviewer means review required.
     *
     * @param  array<string, mixed>  $pullRequest
     */
    private function reviewState(GitHubRepository $repository, array $pullRequest): ?string
    {
        $response = $this->github->paginate("/repos/{$repository->full_name}/pulls/{$pullRequest['number']}/reviews", [], null, self::RECENT_PAGES, false);
        $this->guard($response, allowForbidden: true);

        $verdicts = collect($response->ok ? $response->body : [])
            ->filter(fn (array $review) => in_array($review['state'] ?? null, ['APPROVED', 'CHANGES_REQUESTED'], true))
            ->keyBy(fn (array $review) => $review['user']['login'] ?? '')
            ->pluck('state');

        return match (true) {
            $verdicts->contains('CHANGES_REQUESTED') => GitHubPullRequest::REVIEW_CHANGES_REQUESTED,
            $verdicts->contains('APPROVED') => GitHubPullRequest::REVIEW_APPROVED,
            ! empty($pullRequest['requested_reviewers']) || ! empty($pullRequest['requested_teams']) => GitHubPullRequest::REVIEW_REQUIRED,
            default => null,
        };
    }

    /**
     * Deploys from the repository's signal. "auto" reads GitHub deployments
     * and falls back to merges to the default branch when there are none.
     */
    private function syncDeploys(GitHubRepository $repository): void
    {
        $signal = $repository->deploy_signal ?? GitHubRepository::DEPLOY_SIGNAL_AUTO;

        if (in_array($signal, [GitHubRepository::DEPLOY_SIGNAL_AUTO, GitHubRepository::DEPLOY_SIGNAL_DEPLOYMENTS], true)) {
            $this->syncDeployments($repository);

            $hasDeployments = $repository->deploys()->where('source', GitHubDeploy::SOURCE_DEPLOYMENT)->exists();

            if ($signal === GitHubRepository::DEPLOY_SIGNAL_DEPLOYMENTS || $hasDeployments) {
                return;
            }
        }

        if ($signal === GitHubRepository::DEPLOY_SIGNAL_RELEASES) {
            $this->syncReleases($repository);

            return;
        }

        $this->syncMerges($repository);
    }

    private function syncDeployments(GitHubRepository $repository): void
    {
        if (! $this->can(self::PERMISSION_DEPLOYMENTS)) {
            return;
        }

        $response = $this->github->paginate("/repos/{$repository->full_name}/deployments", [], null, self::RECENT_PAGES);

        if (! $this->usable($response, $repository, 'deployments')) {
            return;
        }

        $lookups = self::DEPLOYMENT_COMMIT_LOOKUPS;
        $storedNames = $repository->deploys()
            ->where('source', GitHubDeploy::SOURCE_DEPLOYMENT)
            ->pluck('name', 'source_id');

        foreach ($response->body as $deployment) {
            $this->saveDeploy($repository, GitHubDeploy::SOURCE_DEPLOYMENT, (string) $deployment['id'], [
                'name' => filled($deployment['description'] ?? null)
                    ? $deployment['description']
                    : $this->deploymentTitle($repository, $deployment, $storedNames->get((string) $deployment['id']), $lookups),
                'ref' => $deployment['ref'] ?? null,
                'sha' => $deployment['sha'] ?? null,
                'environment' => $deployment['environment'] ?? null,
                'actor' => $deployment['creator']['login'] ?? null,
                'html_url' => $repository->html_url.'/deployments',
                'deployed_at' => $this->time($deployment['created_at']),
            ]);
        }
    }

    private function syncReleases(GitHubRepository $repository): void
    {
        if (! $this->can(self::PERMISSION_CONTENTS)) {
            return;
        }

        $response = $this->github->paginate("/repos/{$repository->full_name}/releases", [], null, self::RECENT_PAGES);

        if (! $this->usable($response, $repository, 'releases')) {
            return;
        }

        foreach ($response->body as $release) {
            if (($release['draft'] ?? false) || empty($release['published_at'])) {
                continue;
            }

            $this->saveDeploy($repository, GitHubDeploy::SOURCE_RELEASE, (string) $release['id'], [
                'name' => filled($release['name'] ?? null) ? $release['name'] : $release['tag_name'],
                'ref' => $release['tag_name'] ?? null,
                'sha' => null,
                'environment' => null,
                'actor' => $release['author']['login'] ?? null,
                'html_url' => $release['html_url'] ?? null,
                'deployed_at' => $this->time($release['published_at']),
            ]);
        }
    }

    private function syncMerges(GitHubRepository $repository): void
    {
        if (! $this->can(self::PERMISSION_CONTENTS)) {
            return;
        }

        $response = $this->github->paginate("/repos/{$repository->full_name}/commits", [
            'sha' => $repository->default_branch,
        ], null, self::RECENT_PAGES);

        if (! $this->usable($response, $repository, 'commits')) {
            return;
        }

        foreach ($this->firstParentChain($response->body) as $commit) {
            $this->saveDeploy($repository, GitHubDeploy::SOURCE_MERGE, $commit['sha'], [
                'name' => Str::limit($this->mergeTitle((string) ($commit['commit']['message'] ?? '')), self::TITLE_LENGTH, ''),
                'ref' => $repository->default_branch,
                'sha' => $commit['sha'],
                'environment' => null,
                'actor' => $commit['author']['login'] ?? $commit['commit']['author']['name'] ?? null,
                'html_url' => $commit['html_url'] ?? null,
                'deployed_at' => $this->time($commit['commit']['committer']['date'] ?? $commit['commit']['author']['date'] ?? null),
            ]);
        }
    }

    /**
     * A title for a deployment with no description: the message of the commit
     * it shipped, read from GitHub once and kept. Until then, or when the
     * commit cannot be read, "main @ bf43cea".
     *
     * @param  array<string, mixed>  $deployment
     */
    private function deploymentTitle(GitHubRepository $repository, array $deployment, ?string $stored, int &$lookups): string
    {
        $sha = (string) ($deployment['sha'] ?? '');
        $fallback = trim(($deployment['ref'] ?? '').' @ '.substr($sha, 0, self::SHORT_SHA_LENGTH), ' @');

        if (filled($stored) && $stored !== $fallback && $stored !== ($deployment['ref'] ?? null)) {
            return $stored;
        }

        if ($sha === '' || $lookups <= 0 || ! $this->can(self::PERMISSION_CONTENTS)) {
            return $fallback;
        }

        $lookups--;
        $response = $this->github->get("/repos/{$repository->full_name}/commits/{$sha}", [], false);

        if (! $this->usable($response, $repository, 'deployed commit')) {
            return $fallback;
        }

        $title = $this->mergeTitle((string) ($response->body['commit']['message'] ?? ''));

        return filled($title) ? Str::limit($title, self::TITLE_LENGTH, '') : $fallback;
    }

    /**
     * A commit's first line, except for a pull request merge: GitHub writes
     * "Merge pull request #246 from owner/branch" there and the pull
     * request's title on the third line, so that becomes "#246 <title>".
     */
    private function mergeTitle(string $message): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $message));

        if (preg_match('/^Merge pull request (#\d+) from \S+$/', $lines[0], $match) && filled($lines[2] ?? null)) {
            return $match[1].' '.trim($lines[2]);
        }

        return $lines[0];
    }

    /**
     * The commits that landed on the branch itself, newest first: from the
     * head, follow each commit's first parent. GitHub lists every commit
     * reachable from the branch, so without this the commits a merge brought
     * in would each count as a deploy, at the time they were made on their
     * own branch.
     *
     * @param  array<int, array<string, mixed>>  $commits
     * @return list<array<string, mixed>>
     */
    private function firstParentChain(array $commits): array
    {
        $bySha = array_column($commits, null, 'sha');
        $sha = $commits[0]['sha'] ?? null;
        $chain = [];

        while ($sha !== null && isset($bySha[$sha])) {
            $chain[] = $bySha[$sha];
            $next = $bySha[$sha]['parents'][0]['sha'] ?? null;
            unset($bySha[$sha]);
            $sha = $next;
        }

        return $chain;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function saveDeploy(GitHubRepository $repository, string $source, string $sourceId, array $attributes): void
    {
        if ($attributes['deployed_at'] === null) {
            return;
        }

        GitHubDeploy::query()->updateOrCreate([
            'github_repository_id' => $repository->id,
            'source' => $source,
            'source_id' => $sourceId,
        ], $attributes);
    }

    /**
     * Today's open alert counts per tool, recounted at most hourly. Earlier
     * days keep the counts they ended with.
     */
    private function syncSecurityAlerts(GitHubRepository $repository): void
    {
        $tools = [
            GitHubAlertSnapshot::TOOL_DEPENDABOT => [self::PERMISSION_DEPENDABOT_ALERTS, "/repos/{$repository->full_name}/dependabot/alerts", fn (array $alert) => $alert['security_advisory']['severity'] ?? null],
            GitHubAlertSnapshot::TOOL_CODE_SCANNING => [self::PERMISSION_CODE_SCANNING_ALERTS, "/repos/{$repository->full_name}/code-scanning/alerts", fn (array $alert) => $this->codeScanningSeverity($alert)],
        ];

        foreach ($tools as $tool => [$permission, $path, $severity]) {
            if (! $this->can($permission)) {
                continue;
            }

            $snapshot = $repository->alertSnapshots()->where('tool', $tool)->whereDate('captured_on', today())->first();

            if ($snapshot !== null && $snapshot->updated_at?->gt(now()->subMinutes(self::SECURITY_REFRESH_MINUTES))) {
                continue;
            }

            $response = $this->github->paginate($path, ['state' => 'open'], null, self::ALERT_PAGES, false);

            if (! $this->usable($response, $repository, $tool.' alerts')) {
                continue;
            }

            $counts = array_fill_keys(GitHubAlertSnapshot::SEVERITIES, 0);

            foreach ($response->body as $alert) {
                $level = strtolower((string) $severity($alert));
                $counts[array_key_exists($level, $counts) ? $level : 'low']++;
            }

            $snapshot ??= new GitHubAlertSnapshot(['github_repository_id' => $repository->id, 'tool' => $tool, 'captured_on' => today()]);
            $snapshot->fill($counts);
            $snapshot->updated_at = now();
            $snapshot->save();
        }
    }

    /**
     * Code scanning rates security rules critical to low; other rules only as
     * error, warning or note, which map to high, medium and low.
     *
     * @param  array<string, mixed>  $alert
     */
    private function codeScanningSeverity(array $alert): string
    {
        return $alert['rule']['security_severity_level'] ?? match ($alert['rule']['severity'] ?? null) {
            'error' => 'high',
            'warning' => 'medium',
            default => 'low',
        };
    }

    /**
     * Whether a list came back with data to store. A 304 means nothing changed;
     * a refusal for one repository is logged and the run carries on; a rate
     * limit or an unreachable GitHub stops the run.
     */
    private function usable(GitHubResponse $response, GitHubRepository $repository, string $what): bool
    {
        $this->guard($response, allowForbidden: true);

        if ($response->ok) {
            return ! $response->notModified;
        }

        if (! $response->isForbidden()) {
            Log::warning('GitHub sync skipped part of a repository', [
                'repository' => $repository->full_name,
                'what' => $what,
                'status' => $response->status,
                'error' => $response->error,
            ]);
        }

        return false;
    }

    private function guard(GitHubResponse $response, bool $allowForbidden = false): void
    {
        if ($response->ok || ($allowForbidden && $response->status !== null && ! $response->isRateLimited())) {
            return;
        }

        throw GitHubSyncAborted::from($response);
    }

    private function time(?string $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->setTimezone(config('app.timezone'));
    }

    private function recordAttempt(): void
    {
        Cache::forever(self::STATUS_CACHE_KEY, [...$this->status(), 'last_attempt_at' => now()->toIso8601String(), 'progress' => null]);
    }

    private function recordProgress(int $done, int $total): void
    {
        Cache::forever(self::STATUS_CACHE_KEY, [...$this->status(), 'progress' => ['done' => $done, 'total' => $total]]);
    }

    private function recordSuccess(int $repositories): void
    {
        Cache::forever(self::STATUS_CACHE_KEY, [
            ...$this->status(),
            'last_success_at' => now()->toIso8601String(),
            'consecutive_failures' => 0,
            'error' => null,
            'progress' => null,
            'repositories' => $repositories,
        ]);
    }

    private function recordFailure(string $error): void
    {
        $status = $this->status();

        Cache::forever(self::STATUS_CACHE_KEY, [
            ...$status,
            'consecutive_failures' => $status['consecutive_failures'] + 1,
            'error' => $error,
            'progress' => null,
        ]);

        Log::warning('GitHub sync stopped', ['error' => $error]);
    }
}
