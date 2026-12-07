<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\GitHubAlertSnapshot;
use App\Models\GitHubDeploy;
use App\Models\GitHubPullRequest;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\User;
use App\Services\GitHub\GitHubSyncService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('github_integration', true);
    ConfigService::set('github_organisation', 'example-org');
    ConfigService::set('github_app_id', 104729);
    ConfigService::set('github_installation_id', 58213307);
    ConfigService::set('github_private_key', github_test_key()['private']);
    ConfigService::set('github_permissions', ['metadata' => 'read', 'actions' => 'read', 'vulnerability_alerts' => 'read']);
    Cache::forever(GitHubSyncService::STATUS_CACHE_KEY, ['last_success_at' => now()->subMinutes(2)->toIso8601String(), 'consecutive_failures' => 0]);

    $this->repository = fn (string $name, array $extra = []) => GitHubRepository::create([
        'github_id' => crc32($name),
        'name' => $name,
        'full_name' => "example-org/{$name}",
        'html_url' => "https://github.com/example-org/{$name}",
        'visibility' => 'private',
        'default_branch' => 'main',
        'pushed_at' => now()->subHour(),
        ...$extra,
    ]);

    $this->runFor = fn (GitHubRepository $repository, int $id, string $conclusion, int $minutesAgo) => GitHubWorkflowRun::create([
        'github_repository_id' => $repository->id,
        'run_id' => $id,
        'workflow_name' => 'CI',
        'run_number' => $id,
        'display_title' => 'Fix rounding in fee totals',
        'head_branch' => 'main',
        'head_sha' => str_repeat('a', 40),
        'event' => 'push',
        'status' => 'completed',
        'conclusion' => $conclusion,
        'html_url' => "https://github.com/runs/{$id}",
        'run_started_at' => now()->subMinutes($minutesAgo),
        'completed_at' => now()->subMinutes($minutesAgo - 2),
    ]);

    $this->pullFor = fn (GitHubRepository $repository, int $number, int $idleDays, array $extra = []) => GitHubPullRequest::create([
        'github_repository_id' => $repository->id,
        'github_id' => $repository->id * 1000 + $number,
        'number' => $number,
        'title' => "Pull request {$number}",
        'author' => 'dev',
        'html_url' => "https://github.com/pull/{$number}",
        'opened_at' => now()->subDays($idleDays + 2),
        'github_updated_at' => now()->subDays($idleDays),
        ...$extra,
    ]);

    // payments-api: failing CI, a deploy, a stale PR, critical alerts, linked to a site that is down.
    $this->payments = ($this->repository)('payments-api');
    ($this->runFor)($this->payments, 481, 'success', 90);
    ($this->runFor)($this->payments, 482, 'failure', 30);
    GitHubDeploy::create([
        'github_repository_id' => $this->payments->id,
        'source' => GitHubDeploy::SOURCE_DEPLOYMENT,
        'source_id' => '900',
        'name' => 'v2.14.0',
        'environment' => 'production',
        'actor' => 'deployer',
        'deployed_at' => now()->subMinutes(26),
    ]);
    ($this->pullFor)($this->payments, 7, 9);
    ($this->pullFor)($this->payments, 8, 1);
    ($this->pullFor)($this->payments, 6, 20, ['closed_at' => now()->subDays(19)]);
    GitHubAlertSnapshot::create([
        'github_repository_id' => $this->payments->id,
        'captured_on' => today(),
        'tool' => GitHubAlertSnapshot::TOOL_DEPENDABOT,
        'critical' => 1,
        'high' => 2,
    ]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Payments API',
        'is_active' => true,
        'is_online' => false,
        'last_downtime_at' => now()->subMinutes(14),
        'github_repository_id' => $this->payments->id,
    ]);

    // client-portal: passing, nothing else, not linked.
    $this->portal = ($this->repository)('client-portal');
    ($this->runFor)($this->portal, 500, 'success', 10);

    ($this->repository)('old-site', ['archived' => true]);

    $this->manager = fn () => tap(User::factory()->create())->assignRole('manager');
});

it('lists active repositories with CI, last deploy, pull requests, alerts and linked sites', function () {
    $this->actingAs($this->admin)->get(route('repos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Repos/Index')
            ->where('overview.connected', true)
            ->where('overview.organisation', 'example-org')
            ->where('overview.security', true)
            ->has('overview.repositories', 2)
            ->where('overview.repositories.1.name', 'payments-api')
            ->where('overview.repositories.1.ci.failing', true)
            ->where('overview.repositories.1.ci.number', 482)
            ->where('overview.repositories.1.last_deploy.name', 'v2.14.0')
            ->where('overview.repositories.1.pull_requests.open', 2)
            ->where('overview.repositories.1.pull_requests.stale', 1)
            ->where('overview.repositories.1.security.critical', 1)
            ->where('overview.repositories.1.sites.0.state', 'down')
            ->where('overview.repositories.0.sites', [])
            ->where('overview.summary.repositories', 2)
            ->where('overview.summary.failing_builds', 1)
            ->where('overview.summary.critical_alerts', 1)
            ->where('overview.summary.open_pull_requests', 2)
            ->where('overview.summary.deploys_this_week', now()->subMinutes(26)->isSameWeek(now()) ? 1 : 0));
});

it('filters the table while the tiles keep counting every active repository', function (array $query, array $names) {
    $this->actingAs($this->admin)->get(route('repos.index', $query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.repositories', fn ($rows) => collect($rows)->pluck('name')->all() === $names)
            ->where('overview.summary.repositories', 2));
})->with([
    'failing builds' => [['filter' => 'failing'], ['payments-api']],
    'critical alerts' => [['filter' => 'critical'], ['payments-api']],
    'stale pull requests' => [['filter' => 'stale'], ['payments-api']],
    'not linked' => [['filter' => 'unlinked'], ['client-portal']],
    'search' => [['q' => 'PORTAL'], ['client-portal']],
    'archived shown' => [['archived' => 1], ['client-portal', 'payments-api', 'old-site']],
]);

it('filters by linked site', function () {
    $this->actingAs($this->admin)->get(route('repos.index', ['site' => $this->site->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.repositories', 1)
            ->where('overview.repositories.0.name', 'payments-api')
            ->where('overview.sites.0.name', 'Payments API'));
});

it('rejects a filter it does not know', function () {
    $this->actingAs($this->admin)->get(route('repos.index', ['filter' => 'everything']))
        ->assertSessionHasErrors('filter');
});

it('leaves security counts out for people without the security alerts permission', function () {
    $manager = ($this->manager)();
    Role::findByName('manager')->givePermissionTo(Permission::ViewRepos->value);

    $this->actingAs($manager)->get(route('repos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.security', false)
            ->where('overview.summary.critical_alerts', null)
            ->missing('overview.repositories.1.security')
            ->where('auth.user.can.viewRepos', true)
            ->where('auth.user.can.viewSecurityAlerts', false));

    $this->actingAs($manager)->get(route('repos.index', ['filter' => 'critical']))
        ->assertInertia(fn (Assert $page) => $page->has('overview.repositories', 0));
});

it('leaves security counts out when the GitHub App may not read alerts', function () {
    ConfigService::set('github_permissions', ['metadata' => 'read', 'actions' => 'read']);

    $this->actingAs($this->admin)->get(route('repos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.security', false)
            ->missing('overview.repositories.1.security'));
});

it('reports a GitHub that is not connected', function () {
    ConfigService::set('github_private_key', null);

    $this->actingAs($this->admin)->get(route('repos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('overview.connected', false)->where('overview.enabled', false));
});

it('passes the sync state for the stale banner', function () {
    Cache::forever(GitHubSyncService::STATUS_CACHE_KEY, [
        'last_success_at' => now()->subMinutes(30)->toIso8601String(),
        'consecutive_failures' => 6,
        'error' => 'GitHub could not be reached.',
    ]);

    $this->actingAs($this->admin)->get(route('repos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.sync.consecutive_failures', 6)
            ->where('overview.sync.error', 'GitHub could not be reached.'));
});

it('returns the slide-over with runs, deploys, open pull requests, alerts and the deploy before the outage', function () {
    $this->actingAs($this->admin)->getJson(route('repos.show', $this->payments))
        ->assertOk()
        ->assertJsonPath('data.name', 'payments-api')
        ->assertJsonPath('data.runs.0.number', 482)
        ->assertJsonCount(2, 'data.runs')
        ->assertJsonPath('data.deploys.0.name', 'v2.14.0')
        ->assertJsonPath('data.deploys.0.actor', 'deployer')
        ->assertJsonCount(2, 'data.pull_requests')
        ->assertJsonPath('data.pull_requests.0.number', 7)
        ->assertJsonPath('data.pull_requests.0.stale', true)
        ->assertJsonPath('data.security.dependabot.critical', 1)
        ->assertJsonPath('data.outages.0.site', 'Payments API')
        ->assertJsonPath('data.outages.0.minutes_before', 12)
        ->assertJsonPath('data.failing_since', fn (string $since) => now()->subMinutes(30)->diffInSeconds(Carbon::parse($since), true) < 2);
});

it('flags no deploy when the last one was more than an hour before the outage', function () {
    $this->site->update(['last_downtime_at' => now()->addMinutes(50)]);

    $this->actingAs($this->admin)->getJson(route('repos.show', $this->payments))
        ->assertJsonPath('data.outages', []);
});

it('leaves security counts out of the slide-over without the permission', function () {
    $manager = ($this->manager)();
    Role::findByName('manager')->givePermissionTo(Permission::ViewRepos->value);

    $this->actingAs($manager)->getJson(route('repos.show', $this->payments))
        ->assertOk()
        ->assertJsonMissingPath('data.security');
});

it('answers 404 for a repository gone from GitHub', function () {
    $this->payments->delete();

    $this->actingAs($this->admin)->getJson(route('repos.show', $this->payments->id))->assertNotFound();
});

it('lets only people with the view repos permission see the page or a repository', function () {
    $manager = ($this->manager)();

    $this->actingAs($manager)->get(route('repos.index'))->assertForbidden();
    $this->actingAs($manager)->getJson(route('repos.show', $this->payments))->assertForbidden();

    $this->actingAs($manager)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewRepos', false));

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.can.viewRepos', true)
            ->where('auth.user.can.viewSecurityAlerts', true));
});
