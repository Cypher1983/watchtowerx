<?php

declare(strict_types=1);

use App\Models\GitHubAlertSnapshot;
use App\Models\GitHubDeploy;
use App\Models\GitHubPullRequest;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\ScheduledTask;
use App\Services\GitHub\GitHubSyncService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GH_ALL_PERMISSIONS = [
    'metadata' => 'read',
    'actions' => 'read',
    'pull_requests' => 'read',
    'deployments' => 'read',
    'contents' => 'read',
    'vulnerability_alerts' => 'read',
    'security_events' => 'read',
];

beforeEach(function () {
    Http::preventStrayRequests();
    ConfigService::set('github_integration', true);
    ConfigService::set('github_organisation', 'example-org');
    ConfigService::set('github_app_id', 104729);
    ConfigService::set('github_installation_id', 58213307);
    ConfigService::set('github_private_key', github_test_key()['private']);

    $this->repo = fn (int $id, string $name, array $extra = []) => [
        'id' => $id,
        'name' => $name,
        'full_name' => "example-org/{$name}",
        'html_url' => "https://github.com/example-org/{$name}",
        'private' => true,
        'visibility' => 'private',
        'default_branch' => 'main',
        'archived' => false,
        'pushed_at' => '2026-12-04T07:10:00Z',
        ...$extra,
    ];

    $this->run = fn (int $id, string $conclusion = 'success', array $extra = []) => [
        'id' => $id,
        'name' => 'CI',
        'run_number' => $id,
        'display_title' => 'Fix rounding in fee totals',
        'head_branch' => 'main',
        'head_sha' => str_repeat('a', 40),
        'event' => 'push',
        'status' => 'completed',
        'conclusion' => $conclusion,
        'html_url' => "https://github.com/example-org/payments-api/actions/runs/{$id}",
        'run_started_at' => '2026-12-04T07:12:00Z',
        'updated_at' => '2026-12-04T07:16:00Z',
        ...$extra,
    ];

    $this->pull = fn (int $id, array $extra = []) => [
        'id' => $id,
        'number' => $id,
        'title' => "Pull request {$id}",
        'user' => ['login' => 'dev'],
        'html_url' => "https://github.com/example-org/payments-api/pull/{$id}",
        'state' => 'open',
        'draft' => false,
        'requested_reviewers' => [],
        'requested_teams' => [],
        'created_at' => '2026-11-25T08:00:00Z',
        'updated_at' => '2026-12-03T08:00:00Z',
        'closed_at' => null,
        'merged_at' => null,
        ...$extra,
    ];

    // One linked repository with a little of everything; the stubs can be overridden per test.
    $this->fakeGitHub = function (array $overrides = [], array $permissions = GH_ALL_PERMISSIONS) {
        $base = 'api.github.com/repos/example-org/payments-api';

        // Earlier stubs win over later ones, so each call starts from a fresh fake.
        Http::swap((new HttpFactory(app('events')))->preventStrayRequests());

        Http::fake(array_merge([
            'api.github.com/app/installations/58213307/access_tokens' => Http::response(['token' => 'ghs_TOKEN', 'permissions' => $permissions], 201),
            'api.github.com/installation/repositories*' => Http::response(['total_count' => 1, 'repositories' => [($this->repo)(1, 'payments-api')]]),
            "{$base}/actions/runs*" => Http::response(['workflow_runs' => [($this->run)(482, 'failure'), ($this->run)(481)]]),
            "{$base}/pulls/*/reviews*" => Http::response([
                ['user' => ['login' => 'lead'], 'state' => 'CHANGES_REQUESTED'],
                ['user' => ['login' => 'lead'], 'state' => 'APPROVED'],
            ]),
            "{$base}/pulls*" => Http::response([
                ($this->pull)(7),
                ($this->pull)(6, ['state' => 'closed', 'closed_at' => '2026-12-02T10:00:00Z', 'merged_at' => '2026-12-02T10:00:00Z']),
            ]),
            "{$base}/deployments*" => Http::response([
                ['id' => 900, 'ref' => 'v2.14.0', 'sha' => str_repeat('b', 40), 'environment' => 'production', 'description' => 'v2.14.0', 'created_at' => '2026-12-04T07:16:00Z'],
            ]),
            "{$base}/commits*" => Http::response([]),
            "{$base}/releases*" => Http::response([]),
            "{$base}/dependabot/alerts*" => Http::response([
                ['security_advisory' => ['severity' => 'critical']],
                ['security_advisory' => ['severity' => 'high']],
                ['security_advisory' => ['severity' => 'high']],
            ]),
            "{$base}/code-scanning/alerts*" => Http::response([
                ['rule' => ['security_severity_level' => 'medium', 'severity' => 'warning']],
                ['rule' => ['severity' => 'error']],
            ]),
        ], $overrides));
    };

    $this->sync = fn () => app(GitHubSyncService::class)->sync();
});

it('stores repositories, default-branch runs, pull requests, deploys and alert counts', function () {
    ($this->fakeGitHub)();

    $result = ($this->sync)();

    expect($result->ok)->toBeTrue()->and($result->repositories)->toBe(1);

    $repository = GitHubRepository::sole();
    expect($repository->full_name)->toBe('example-org/payments-api')
        ->and($repository->visibility)->toBe('private')
        ->and($repository->synced_at)->not->toBeNull();

    expect(GitHubWorkflowRun::orderByDesc('run_id')->first())
        ->run_id->toBe(482)
        ->conclusion->toBe('failure')
        ->isFailing()->toBeTrue()
        ->completed_at->not->toBeNull();

    expect(GitHubPullRequest::where('number', 7)->sole()->review_state)->toBe(GitHubPullRequest::REVIEW_APPROVED)
        ->and(GitHubPullRequest::where('number', 6)->sole()->merged_at)->not->toBeNull()
        ->and(GitHubPullRequest::open()->count())->toBe(1);

    expect(GitHubDeploy::sole())
        ->source->toBe(GitHubDeploy::SOURCE_DEPLOYMENT)
        ->name->toBe('v2.14.0')
        ->environment->toBe('production');

    $dependabot = GitHubAlertSnapshot::where('tool', GitHubAlertSnapshot::TOOL_DEPENDABOT)->sole();
    $codeScanning = GitHubAlertSnapshot::where('tool', GitHubAlertSnapshot::TOOL_CODE_SCANNING)->sole();
    expect([$dependabot->critical, $dependabot->high, $dependabot->medium, $dependabot->low])->toBe([1, 2, 0, 0])
        ->and([$codeScanning->critical, $codeScanning->high, $codeScanning->medium])->toBe([0, 1, 1]);
});

it('stores GitHub times in the app timezone', function () {
    ($this->fakeGitHub)();

    ($this->sync)();

    expect(GitHubRepository::sole()->pushed_at->equalTo(Carbon::parse('2026-12-04T07:10:00Z')))->toBeTrue();
});

it('updates rows on the next run instead of duplicating them', function () {
    ($this->fakeGitHub)();
    ($this->sync)();
    ($this->sync)();

    expect(GitHubRepository::count())->toBe(1)
        ->and(GitHubWorkflowRun::count())->toBe(2)
        ->and(GitHubPullRequest::count())->toBe(2)
        ->and(GitHubDeploy::count())->toBe(1)
        ->and(GitHubAlertSnapshot::count())->toBe(2);
});

it('reads only default-branch runs', function () {
    ($this->fakeGitHub)();

    ($this->sync)();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/actions/runs') && $request['branch'] === 'main');
});

it('keeps a pull request after it closes, with its closed date', function () {
    ($this->fakeGitHub)();
    ($this->sync)();

    ($this->fakeGitHub)(['api.github.com/repos/example-org/payments-api/pulls*' => Http::response([
        ($this->pull)(7, ['state' => 'closed', 'closed_at' => '2026-12-04T09:00:00Z', 'updated_at' => '2026-12-04T09:00:00Z']),
    ])]);
    ($this->sync)();

    expect(GitHubPullRequest::where('number', 7)->sole()->closed_at)->not->toBeNull()
        ->and(GitHubPullRequest::count())->toBe(2);
});

it('soft-deletes a repository gone from GitHub and keeps its history', function () {
    ($this->fakeGitHub)();
    ($this->sync)();

    ($this->fakeGitHub)(['api.github.com/installation/repositories*' => Http::response(['total_count' => 0, 'repositories' => []])]);
    ($this->sync)();

    expect(GitHubRepository::count())->toBe(0)
        ->and(GitHubRepository::withTrashed()->count())->toBe(1)
        ->and(GitHubWorkflowRun::count())->toBe(2);
});

it('restores a repository that comes back', function () {
    ($this->fakeGitHub)();
    ($this->sync)();
    GitHubRepository::sole()->delete();

    ($this->sync)();

    expect(GitHubRepository::count())->toBe(1);
});

it('keeps archived repositories but reads nothing else for them', function () {
    ($this->fakeGitHub)(['api.github.com/installation/repositories*' => Http::response(['repositories' => [($this->repo)(1, 'payments-api', ['archived' => true])]])]);

    ($this->sync)();

    expect(GitHubRepository::sole()->archived)->toBeTrue();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/actions/runs'));
});

it('falls back to merges to the default branch when a repository has no deployments', function () {
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response([
            ['sha' => str_repeat('c', 40), 'html_url' => 'https://github.com/example-org/payments-api/commit/c', 'commit' => ['message' => "Merge pull request #7\n\nDetails", 'committer' => ['date' => '2026-12-04T07:31:00Z']]],
        ]),
    ]);

    ($this->sync)();

    expect(GitHubDeploy::sole())
        ->source->toBe(GitHubDeploy::SOURCE_MERGE)
        ->name->toBe('Merge pull request #7');
});

it('counts only first-parent commits on the default branch as merges, not the commits a merge brought in', function () {
    $commit = fn (string $sha, array $parents, string $message, string $date) => [
        'sha' => str_repeat($sha, 40),
        'parents' => array_map(fn (string $parent) => ['sha' => str_repeat($parent, 40)], $parents),
        'html_url' => "https://github.com/example-org/payments-api/commit/{$sha}",
        'commit' => ['message' => $message, 'committer' => ['date' => $date]],
    ];

    // GitHub lists every commit reachable from main, newest first: the merge
    // commit, the two commits of the merged branch, then main before it.
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response([
            $commit('d', ['a', 'c'], "Merge pull request #8 from example-org/feature\n\nWarehouse filter", '2026-12-04T09:00:00Z'),
            $commit('c', ['b'], 'test(products): cover the warehouse filter', '2026-12-04T08:30:00Z'),
            $commit('b', ['a'], 'feat(products): add a warehouse filter', '2026-12-04T08:00:00Z'),
            $commit('a', ['0'], 'fix: direct push to main', '2026-12-04T07:00:00Z'),
        ]),
    ]);

    ($this->sync)();

    expect(GitHubDeploy::orderByDesc('deployed_at')->pluck('sha')->all())
        ->toBe([str_repeat('d', 40), str_repeat('a', 40)]);
});

it('titles a merge deploy by what it merged', function (string $message, string $title) {
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response([
            ['sha' => str_repeat('e', 40), 'parents' => [], 'html_url' => 'https://github.com/example-org/payments-api/commit/e', 'commit' => ['message' => $message, 'committer' => ['date' => '2026-12-04T09:00:00Z']]],
        ]),
    ]);

    ($this->sync)();

    expect(GitHubDeploy::sole()->name)->toBe($title);
})->with([
    'pull request' => ["Merge pull request #246 from example-org/dev\n\nWarehouse filter\n\nAdds a filter.", '#246 Warehouse filter'],
    'pull request without a title' => ['Merge pull request #246 from example-org/dev', 'Merge pull request #246 from example-org/dev'],
    'squash merge' => ["Add a warehouse filter (#247)\n\n* feat: filter", 'Add a warehouse filter (#247)'],
    'direct push' => ['fix: typo in the footer', 'fix: typo in the footer'],
]);

it('titles a deployment without a description by the commit it shipped, looked up once', function () {
    $sha = str_repeat('f', 40);
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([
            ['id' => 901, 'ref' => 'main', 'sha' => $sha, 'environment' => 'staging', 'description' => null, 'created_at' => '2026-12-04T08:00:00Z'],
        ]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response([
            'sha' => $sha, 'commit' => ['message' => "Merge pull request #12 from example-org/dev\n\nMember import"],
        ]),
    ]);

    ($this->sync)();
    ($this->sync)();

    expect(GitHubDeploy::sole()->name)->toBe('#12 Member import');
    expect(collect(Http::recorded())->filter(fn (array $pair) => str_contains($pair[0]->url(), "/commits/{$sha}"))->count())->toBe(1);
});

it('names a deployment by its ref and short sha when its commit cannot be read', function () {
    $sha = str_repeat('f', 40);
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([
            ['id' => 901, 'ref' => 'main', 'sha' => $sha, 'environment' => 'staging', 'description' => '', 'created_at' => '2026-12-04T08:00:00Z'],
        ]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response(['message' => 'Not Found'], 404),
    ]);

    ($this->sync)();

    expect(GitHubDeploy::sole()->name)->toBe('main @ fffffff');
});

it('keeps who triggered each deployment and workflow run', function () {
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/actions/runs*' => Http::response(['workflow_runs' => [
            ($this->run)(482, 'failure', ['actor' => ['login' => 'pusher'], 'triggering_actor' => ['login' => 'rerunner']]),
            ($this->run)(481, 'success', ['actor' => ['login' => 'pusher']]),
        ]]),
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([
            ['id' => 900, 'ref' => 'main', 'sha' => str_repeat('b', 40), 'environment' => 'production', 'description' => 'v2.14.0', 'creator' => ['login' => 'github-actions[bot]'], 'created_at' => '2026-12-04T07:16:00Z'],
        ]),
    ]);

    ($this->sync)();

    expect(GitHubWorkflowRun::orderBy('run_id')->pluck('actor')->all())->toBe(['pusher', 'rerunner'])
        ->and(GitHubDeploy::sole()->actor)->toBe('github-actions[bot]');
});

it('keeps who merged, falling back to the commit author name off GitHub', function () {
    $commit = fn (string $sha, array $parents, ?array $author, string $name) => [
        'sha' => str_repeat($sha, 40),
        'parents' => array_map(fn (string $parent) => ['sha' => str_repeat($parent, 40)], $parents),
        'author' => $author,
        'html_url' => "https://github.com/example-org/payments-api/commit/{$sha}",
        'commit' => ['message' => "Commit {$sha}", 'author' => ['name' => $name], 'committer' => ['date' => '2026-12-04T09:00:00Z']],
    ];
    ($this->fakeGitHub)([
        'api.github.com/repos/example-org/payments-api/deployments*' => Http::response([]),
        'api.github.com/repos/example-org/payments-api/commits*' => Http::response([
            $commit('b', ['a'], ['login' => 'merger'], 'Merger Name'),
            $commit('a', [], null, 'Unlinked Dev'),
        ]),
    ]);

    ($this->sync)();

    expect(GitHubDeploy::orderBy('sha')->pluck('actor')->all())->toBe(['Unlinked Dev', 'merger']);
});

it('keeps who published a release', function () {
    ($this->fakeGitHub)(['api.github.com/repos/example-org/payments-api/releases*' => Http::response([
        ['id' => 51, 'name' => 'v1.3.0', 'tag_name' => 'v1.3.0', 'draft' => false, 'author' => ['login' => 'releaser'], 'published_at' => '2026-12-03T16:02:00Z', 'html_url' => 'https://github.com/r'],
    ])]);
    ($this->sync)();
    GitHubRepository::sole()->update(['deploy_signal' => GitHubRepository::DEPLOY_SIGNAL_RELEASES]);

    ($this->sync)();

    expect(GitHubDeploy::where('source', GitHubDeploy::SOURCE_RELEASE)->sole()->actor)->toBe('releaser');
});

it('reads releases for a repository that ships by release', function () {
    ($this->fakeGitHub)(['api.github.com/repos/example-org/payments-api/releases*' => Http::response([
        ['id' => 51, 'name' => '', 'tag_name' => 'v1.3.0', 'draft' => false, 'published_at' => '2026-12-03T16:02:00Z', 'html_url' => 'https://github.com/r'],
        ['id' => 52, 'name' => 'Draft', 'tag_name' => 'v1.4.0', 'draft' => true, 'published_at' => null],
    ])]);
    ($this->sync)();
    GitHubRepository::sole()->update(['deploy_signal' => GitHubRepository::DEPLOY_SIGNAL_RELEASES]);

    ($this->sync)();

    expect(GitHubDeploy::where('source', GitHubDeploy::SOURCE_RELEASE)->sole()->name)->toBe('v1.3.0');
});

it('recounts security alerts at most hourly and keeps one row a day', function () {
    // Midday, so the hour's jump below never crosses midnight into a new day's row.
    $this->travelTo(now()->setTime(12, 0));
    ($this->fakeGitHub)();
    ($this->sync)();
    ($this->sync)();

    $dependabotCalls = fn () => collect(Http::recorded())->filter(fn (array $pair) => str_contains($pair[0]->url(), 'dependabot'))->count();
    expect($dependabotCalls())->toBe(1);

    $this->travel(61)->minutes();
    ($this->sync)();

    expect($dependabotCalls())->toBe(2)
        ->and(GitHubAlertSnapshot::where('tool', GitHubAlertSnapshot::TOOL_DEPENDABOT)->count())->toBe(1);
});

it('skips what the installation may not read and saves what it grants', function () {
    $granted = ['metadata' => 'read', 'actions' => 'read', 'pull_requests' => 'read', 'contents' => 'read', 'vulnerability_alerts' => 'read'];
    ($this->fakeGitHub)([], $granted);

    $result = ($this->sync)();

    expect($result->ok)->toBeTrue()
        ->and(app_config('github_permissions'))->toEqual($granted)
        ->and(GitHubAlertSnapshot::where('tool', GitHubAlertSnapshot::TOOL_CODE_SCANNING)->count())->toBe(0);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'code-scanning')
        || str_contains($request->url(), '/deployments'));
});

it('carries on past a repository that refuses one list', function () {
    ($this->fakeGitHub)(['api.github.com/repos/example-org/payments-api/dependabot/alerts*' => Http::response(['message' => 'Dependabot alerts are disabled for this repository.'], 403)]);

    $result = ($this->sync)();

    expect($result->ok)->toBeTrue()
        ->and(GitHubWorkflowRun::count())->toBe(2);
});

it('stops and records the failure when GitHub hits its rate limit', function () {
    ($this->fakeGitHub)(['api.github.com/repos/example-org/payments-api/actions/runs*' => Http::response(['message' => 'API rate limit exceeded'], 403, [
        'X-RateLimit-Remaining' => '0',
        'X-RateLimit-Reset' => (string) now()->addMinutes(8)->timestamp,
    ])]);

    $result = ($this->sync)();

    expect($result->ok)->toBeFalse()
        ->and($result->error)->toContain('request limit')
        ->and(app(GitHubSyncService::class)->status())
        ->consecutive_failures->toBe(1)
        ->last_success_at->toBeNull();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/pulls'));
});

it('counts consecutive failures and clears them on the next success', function () {
    Http::fake([
        'api.github.com/app/*' => Http::response(['token' => 'ghs_TOKEN', 'permissions' => GH_ALL_PERMISSIONS], 201),
        'api.github.com/*' => fn () => throw new ConnectionException('timed out'),
    ]);
    ($this->sync)();
    ($this->sync)();

    expect(app(GitHubSyncService::class)->status()['consecutive_failures'])->toBe(2);

    Cache::forget('github:etag:'.sha1('/installation/repositories?'.http_build_query(['per_page' => 100, 'page' => 1])));
    ($this->fakeGitHub)();
    ($this->sync)();

    expect(app(GitHubSyncService::class)->status())
        ->consecutive_failures->toBe(0)
        ->error->toBeNull()
        ->last_success_at->not->toBeNull();
});

it('does nothing while syncing is off', function () {
    ConfigService::set('github_integration', false);
    Http::fake();

    $result = ($this->sync)();

    expect($result->skipped)->toBeTrue();
    Http::assertNothingSent();
});

it('runs from the github:sync command', function () {
    ($this->fakeGitHub)();

    $this->artisan('github:sync')
        ->expectsOutput('Synced 1 repositories.')
        ->assertSuccessful();
});

it('fails the command when the sync stops', function () {
    Http::fake(['api.github.com/*' => fn () => throw new ConnectionException('timed out')]);

    $this->artisan('github:sync')->assertFailed();
});

it('schedules github:sync every 5 minutes, disabled until an admin turns it on', function () {
    // Run the migration here: tests using DatabaseTruncation empty migration-seeded rows.
    $migration = require database_path('migrations/2026_12_04_000012_schedule_github_sync.php');
    $migration->up();
    $migration->up();

    $task = ScheduledTask::where('command', 'github:sync')->sole();

    expect($task->cron_expression)->toBe('*/5 * * * *')
        ->and($task->is_enabled)->toBeFalse()
        ->and(ScheduledTask::isAllowedCommand('github:sync'))->toBeTrue();
});
