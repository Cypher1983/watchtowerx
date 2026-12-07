<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\GitHubDeploy;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\User;
use App\Services\GitHub\DeployContextService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);

    $this->repository = fn (string $name) => GitHubRepository::create([
        'github_id' => crc32($name),
        'name' => $name,
        'full_name' => "example-org/{$name}",
        'html_url' => "https://github.com/example-org/{$name}",
        'visibility' => 'private',
        'default_branch' => 'main',
        'pushed_at' => now()->subHour(),
    ]);

    $this->runFor = fn (GitHubRepository $repository, int $id, string $conclusion, int $minutesAgo, string $branch = 'main') => GitHubWorkflowRun::create([
        'github_repository_id' => $repository->id,
        'run_id' => $id,
        'workflow_name' => 'CI',
        'run_number' => $id,
        'display_title' => 'Fix rounding in fee totals',
        'head_branch' => $branch,
        'head_sha' => str_repeat('a', 40),
        'event' => 'push',
        'status' => 'completed',
        'conclusion' => $conclusion,
        'html_url' => "https://github.com/runs/{$id}",
        'run_started_at' => now()->subMinutes($minutesAgo),
        'completed_at' => now()->subMinutes($minutesAgo - 2),
    ]);

    $this->deployFor = fn (GitHubRepository $repository, string $name, int $minutesAgo) => GitHubDeploy::create([
        'github_repository_id' => $repository->id,
        'source' => GitHubDeploy::SOURCE_RELEASE,
        'source_id' => $name,
        'name' => $name,
        'ref' => $name,
        'sha' => str_repeat('b', 40),
        'html_url' => "https://github.com/releases/{$name}",
        'deployed_at' => now()->subMinutes($minutesAgo),
    ]);

    $this->payments = ($this->repository)('payments-api');
    $this->system = MonitoredSystem::factory()->create([
        'name' => 'Payments API',
        'is_active' => true,
        'resolv_application_slug' => 'payments-api',
        'github_repository_id' => $this->payments->id,
    ]);
});

it('shows the last deploy and CI status on a linked system tile', function () {
    ($this->runFor)($this->payments, 481, 'success', 90);
    ($this->runFor)($this->payments, 482, 'failure', 30);
    ($this->deployFor)($this->payments, 'v2.4.0', 300);
    ($this->deployFor)($this->payments, 'v2.4.1', 120);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OpsBoard/Index')
            ->where("github.systems.{$this->system->id}.repository.full_name", 'example-org/payments-api')
            ->where("github.systems.{$this->system->id}.last_deploy.name", 'v2.4.1')
            ->where("github.systems.{$this->system->id}.ci.conclusion", 'failure')
            ->where("github.systems.{$this->system->id}.ci.failing", true)
            ->where("github.systems.{$this->system->id}.deploy_before_outage", null));
});

it('leaves systems without a repository out of the deploy context', function () {
    $other = MonitoredSystem::factory()->create(['name' => 'Portal', 'is_active' => true, 'resolv_application_slug' => 'portal']);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has("github.systems.{$this->system->id}")
            ->missing("github.systems.{$other->id}"));
});

it('flags a deploy in the hour before a system went down', function () {
    $this->system->update(['is_online' => false, 'last_downtime_at' => now()->subMinutes(20)]);
    ($this->deployFor)($this->payments, 'v2.4.0', 200);
    ($this->deployFor)($this->payments, 'v2.4.1', 65);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("github.systems.{$this->system->id}.deploy_before_outage.deploy.name", 'v2.4.1')
            ->where("github.systems.{$this->system->id}.deploy_before_outage.minutes_before", 45));
});

it('does not flag a deploy more than an hour before the outage, or a system that is up', function () {
    $this->system->update(['is_online' => false, 'last_downtime_at' => now()->subMinutes(20)]);
    ($this->deployFor)($this->payments, 'v2.4.0', 90);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("github.systems.{$this->system->id}.deploy_before_outage", null));

    $this->system->update(['is_online' => true]);
    ($this->deployFor)($this->payments, 'v2.4.1', 30);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("github.systems.{$this->system->id}.deploy_before_outage", null));
});

it('gives the timeline deploys and failed default-branch builds from the last day', function () {
    ($this->deployFor)($this->payments, 'v2.4.1', 40);
    ($this->deployFor)($this->payments, 'v2.3.0', 60 * 30);
    ($this->runFor)($this->payments, 482, 'failure', 25);
    ($this->runFor)($this->payments, 483, 'failure', 15, 'feature/fees');
    ($this->runFor)($this->payments, 484, 'success', 5);

    $events = app(DeployContextService::class)->events([$this->system->id], now()->subDay());

    expect(array_map(fn ($e) => [$e['type'], $e['title'], $e['repository']], $events))->toBe([
        ['release', 'v2.4.1', 'example-org/payments-api'],
        ['failed_build', 'CI #482', 'example-org/payments-api'],
    ]);
});

it('types each timeline deploy by how the repository ships, with where it went', function () {
    $deploy = fn (string $source, string $name, ?string $ref, ?string $environment, int $minutesAgo) => GitHubDeploy::create([
        'github_repository_id' => $this->payments->id,
        'source' => $source,
        'source_id' => $name,
        'name' => $name,
        'ref' => $ref,
        'environment' => $environment,
        'deployed_at' => now()->subMinutes($minutesAgo),
    ]);
    $deploy(GitHubDeploy::SOURCE_MERGE, '#246 Warehouse filter', 'main', null, 10);
    $deploy(GitHubDeploy::SOURCE_DEPLOYMENT, 'Fix the fee totals', 'main', 'production', 20);
    $deploy(GitHubDeploy::SOURCE_RELEASE, 'v2.4.1', 'v2.4.1', null, 30);
    GitHubDeploy::where('source', GitHubDeploy::SOURCE_MERGE)->update(['actor' => 'merger']);

    $events = app(DeployContextService::class)->events([$this->system->id], now()->subDay());

    expect(array_map(fn ($e) => [$e['type'], $e['title'], $e['target'], $e['actor']], $events))->toBe([
        [DeployContextService::EVENT_MERGE, '#246 Warehouse filter', 'main', 'merger'],
        [DeployContextService::EVENT_DEPLOY, 'Fix the fee totals', 'production', null],
        [DeployContextService::EVENT_RELEASE, 'v2.4.1', null, null],
    ]);
});

it('gives the timeline only events of repositories linked to the systems asked for', function () {
    $unlinked = ($this->repository)('internal-tools');
    ($this->deployFor)($unlinked, 'v9.0.0', 10);
    ($this->runFor)($unlinked, 900, 'failure', 10);

    expect(app(DeployContextService::class)->events([$this->system->id], now()->subDay()))->toBe([]);
});

it('keeps the GitHub context from people without view repos', function () {
    ($this->deployFor)($this->payments, 'v2.4.1', 40);
    $manager = tap(User::factory()->create())->assignRole('manager');
    Role::findByName('manager')->givePermissionTo(Permission::ViewOpsBoard->value);

    $this->actingAs($manager)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('board.systems', 1)
            ->where('github', null));

    Role::findByName('manager')->givePermissionTo(Permission::ViewRepos->value);

    $this->actingAs($manager->fresh())->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("github.systems.{$this->system->id}.last_deploy.name", 'v2.4.1'));
});

it('shows deploys without CI when the app cannot read Actions', function () {
    ConfigService::set('github_permissions', ['metadata' => 'read', 'contents' => 'read']);
    ($this->deployFor)($this->payments, 'v2.4.1', 40);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where("github.systems.{$this->system->id}.ci", null)
            ->where("github.systems.{$this->system->id}.last_deploy.name", 'v2.4.1')
            ->missing('github.timeline'));
});

it('ignores a soft-deleted repository', function () {
    ($this->deployFor)($this->payments, 'v2.4.1', 40);
    $this->payments->delete();

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing("github.systems.{$this->system->id}"));
});
