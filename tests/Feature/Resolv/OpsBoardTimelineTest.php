<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\GitHubDeploy;
use App\Models\GitHubRepository;
use App\Models\GitHubWorkflowRun;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemCronJobEvent;
use App\Models\MonitoredSystemStatusLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Resolv\OpsBoardService;
use App\Services\Resolv\OpsBoardTimelineService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00:00'));

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    // What Resolv's ticket activity endpoint answers; a test may swap in a failure.
    $this->ticketEvents = [];
    $this->ticketActivity = fn () => Http::response(['data' => $this->ticketEvents]);
    Http::fake(['resolv.example/api/v1/ticket-activity*' => fn () => ($this->ticketActivity)()]);

    $this->payments = MonitoredSystem::factory()->create(['name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api']);

    // HTTP checks one minute apart from $start.
    $this->checks = function (MonitoredSystem $system, string $start, array $statuses): void {
        foreach ($statuses as $i => $status) {
            MonitoredSystemStatusLog::factory()->create([
                'monitored_system_id' => $system->id, 'status' => $status, 'source' => 'http',
                'checked_at' => Carbon::parse($start)->addMinutes($i),
            ]);
        }
    };

    $this->timeline = fn (bool $repos = false) => app(OpsBoardTimelineService::class)->timeline($repos);
});

it('turns HTTP checks into outages and recoveries, newest first', function () {
    ($this->checks)($this->payments, '2026-12-05 09:00', ['Up', 'Down', 'Down', 'Down', 'Down', 'Down', 'Down', 'Up']);

    expect(array_map(fn ($e) => [$e['type'], $e['title'], $e['at']], ($this->timeline)()['events']))->toBe([
        ['recovered', 'Payments API recovered after 6m', '2026-12-05T09:07:00+02:00'],
        ['outage', 'Payments API went down', '2026-12-05T09:01:00+02:00'],
    ]);
});

it('leaves out checks older than a day and systems not linked to Resolv', function () {
    ($this->checks)($this->payments, '2026-12-04 10:00', ['Up', 'Down']);
    $unlinked = MonitoredSystem::factory()->create(['is_active' => true]);
    ($this->checks)($unlinked, '2026-12-05 10:00', ['Up', 'Down']);

    expect(($this->timeline)()['events'])->toBe([]);
});

it('shows confirmed beacon silences and their end', function () {
    MonitoredSystemBeaconError::create([
        'monitored_system_id' => $this->payments->id, 'type' => 'silence', 'consecutive_failures' => 3,
        'message' => 'No beacon', 'occurred_at' => '2026-12-05 08:00:00', 'resolved_at' => '2026-12-05 10:05:00',
    ]);
    MonitoredSystemBeaconError::create([
        'monitored_system_id' => $this->payments->id, 'type' => 'silence', 'consecutive_failures' => 1,
        'message' => 'One late beacon', 'occurred_at' => '2026-12-05 11:00:00',
    ]);

    expect(array_column(($this->timeline)()['events'], 'title'))->toBe([
        'Payments API beacon back after 2h 5m',
        'Payments API beacon went silent',
    ]);
});

it('shows cron job problems and recoveries from the last day', function () {
    foreach ([
        ['type' => 'failed', 'detail' => 'failed (exit code 2)', 'occurred_at' => '2026-12-05 02:05:00'],
        ['type' => 'overdue', 'detail' => 'missed its schedule (0 3 * * *)', 'occurred_at' => '2026-12-05 03:10:00'],
        ['type' => 'recovered', 'detail' => null, 'occurred_at' => '2026-12-05 04:00:00'],
        ['type' => 'failed', 'detail' => 'failed', 'occurred_at' => '2026-12-04 02:05:00'],
    ] as $event) {
        MonitoredSystemCronJobEvent::create(['monitored_system_id' => $this->payments->id, 'job_name' => 'backup', ...$event]);
    }

    expect(array_map(fn ($e) => [$e['type'], $e['title'], $e['detail']], ($this->timeline)()['events']))->toBe([
        ['cron_recovered', 'Payments API: backup recovered', 'beaconx-cron'],
        ['cron_failed', 'Payments API: backup missed its schedule (0 3 * * *)', 'beaconx-cron'],
        ['cron_failed', 'Payments API: backup failed (exit code 2)', 'beaconx-cron'],
    ]);
});

it('adds Resolv ticket events for the linked applications', function () {
    $this->ticketEvents = [
        ['type' => 'assigned', 'at' => '2026-12-05T09:31:00+02:00', 'reference_id' => 'TKT-00412', 'subject' => 'Payments API not responding',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => 'Thandi M.', 'from' => null, 'to' => 'Thandi M.', 'url' => 'https://resolv.example/tickets/412'],
        ['type' => 'status', 'at' => '2026-12-05T09:20:00+02:00', 'reference_id' => 'TKT-00398', 'subject' => 'Slow',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => null, 'from' => 'closed', 'to' => 'open', 'url' => null],
        ['type' => 'opened', 'at' => '2026-12-05T09:28:00+02:00', 'reference_id' => 'TKT-00412', 'subject' => 'Payments API not responding',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => null, 'from' => null, 'to' => 'urgent', 'url' => 'https://resolv.example/tickets/412'],
    ];

    $timeline = ($this->timeline)();

    expect($timeline['tickets_error'])->toBeNull()
        ->and($timeline['events'][0])->toBe([
            'type' => 'ticket_assigned',
            'at' => '2026-12-05T09:31:00+02:00',
            'title' => 'TKT-00412 assigned to Thandi M.',
            'detail' => 'Resolv · Payments API · by Thandi M.',
            'source' => 'resolv',
            'url' => 'https://resolv.example/tickets/412',
            'priority' => null,
            'environment' => 'Production',
        ])
        ->and(array_column($timeline['events'], 'priority'))->toBe([null, 'urgent', null])
        ->and(array_column($timeline['events'], 'title'))->toBe([
            'TKT-00412 assigned to Thandi M.',
            'TKT-00412 opened: Payments API not responding',
            'TKT-00398 reopened',
        ]);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/ticket-activity')
        && $request['application'] === 'payments-api'
        && $request['since'] === '2026-12-04T12:00:00+02:00');
});

it('gives the new priority on priority changes and none on other ticket events', function () {
    $this->ticketEvents = [
        ['type' => 'priority', 'at' => '2026-12-05T09:40:00+02:00', 'reference_id' => 'TKT-00412', 'subject' => 'Payments API not responding',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => 'Thandi M.', 'from' => 'high', 'to' => 'urgent', 'url' => null],
        ['type' => 'status', 'at' => '2026-12-05T09:35:00+02:00', 'reference_id' => 'TKT-00412', 'subject' => 'Payments API not responding',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => null, 'from' => 'open', 'to' => 'pending', 'url' => null],
    ];

    expect(array_map(fn ($e) => [$e['title'], $e['priority']], ($this->timeline)()['events']))->toBe([
        ['TKT-00412 priority high → urgent', 'urgent'],
        ['TKT-00412 pending', null],
    ]);
});

it('orders ticket events by time when Resolv answers in another timezone', function () {
    ($this->checks)($this->payments, '2026-12-05 09:13', ['Up', 'Down']);
    // 09:20 at +02:00, sent in UTC.
    $this->ticketEvents = [
        ['type' => 'opened', 'at' => '2026-12-05T07:20:00+00:00', 'reference_id' => 'TKT-00412', 'subject' => 'Payments API not responding',
            'application' => ['slug' => 'payments-api', 'name' => 'Payments API'], 'actor' => null, 'from' => null, 'to' => 'urgent', 'url' => null],
    ];

    expect(array_column(($this->timeline)()['events'], 'title'))->toBe([
        'TKT-00412 opened: Payments API not responding',
        'Payments API went down',
    ]);
});

it('keeps the timeline and says why when Resolv has no ticket events to give', function () {
    // An older Resolv, without the endpoint.
    $this->ticketActivity = fn () => Http::response(['message' => 'Not Found'], 404);
    ($this->checks)($this->payments, '2026-12-05 09:00', ['Up', 'Down']);

    $timeline = ($this->timeline)();

    expect($timeline['events'])->toHaveCount(1)
        ->and($timeline['tickets_error'])->not->toBeNull();
});

it('asks Resolv nothing while the integration is off', function () {
    ConfigService::set('resolv_integration', false);

    expect(($this->timeline)())->toBe(['events' => [], 'tickets_error' => null]);
    Http::assertNothingSent();
});

it('shows deploys only to people who may see repositories', function () {
    $repository = GitHubRepository::create([
        'github_id' => 1, 'name' => 'payments-api', 'full_name' => 'example-org/payments-api',
        'html_url' => 'https://github.com/example-org/payments-api', 'visibility' => 'private', 'default_branch' => 'main',
    ]);
    $this->payments->update(['github_repository_id' => $repository->id]);
    GitHubDeploy::create([
        'github_repository_id' => $repository->id, 'source' => GitHubDeploy::SOURCE_RELEASE, 'source_id' => 'v2.4.1',
        'name' => 'v2.4.1', 'ref' => 'v2.4.1', 'sha' => str_repeat('b', 40),
        'html_url' => 'https://github.com/releases/v2.4.1', 'deployed_at' => '2026-12-05 09:10:00',
    ]);

    expect(array_column(($this->timeline)(true)['events'], 'title'))->toBe(['v2.4.1'])
        ->and(($this->timeline)(false)['events'])->toBe([]);
});

it('titles GitHub events by what shipped or failed, and says where it went', function () {
    $repository = GitHubRepository::create([
        'github_id' => 1, 'name' => 'payments-api', 'full_name' => 'example-org/payments-api',
        'html_url' => 'https://github.com/example-org/payments-api', 'visibility' => 'private', 'default_branch' => 'main',
    ]);
    $this->payments->update(['github_repository_id' => $repository->id]);
    GitHubDeploy::create([
        'github_repository_id' => $repository->id, 'source' => GitHubDeploy::SOURCE_MERGE, 'source_id' => str_repeat('c', 40),
        'name' => '#246 Warehouse filter', 'ref' => 'main', 'sha' => str_repeat('c', 40), 'actor' => 'merger', 'deployed_at' => '2026-12-05 11:00:00',
    ]);
    GitHubDeploy::create([
        'github_repository_id' => $repository->id, 'source' => GitHubDeploy::SOURCE_DEPLOYMENT, 'source_id' => '900',
        'name' => 'Fix the fee totals', 'ref' => 'main', 'environment' => 'production', 'deployed_at' => '2026-12-05 10:00:00',
    ]);
    GitHubWorkflowRun::create([
        'github_repository_id' => $repository->id, 'run_id' => 482, 'workflow_name' => 'CI', 'run_number' => 482,
        'head_branch' => 'main', 'head_sha' => str_repeat('a', 40), 'event' => 'push', 'actor' => 'pusher', 'status' => 'completed',
        'conclusion' => 'failure', 'html_url' => 'https://github.com/runs/482', 'run_started_at' => '2026-12-05 09:00:00',
    ]);

    expect(array_map(fn ($e) => [$e['type'], $e['title'], $e['detail']], ($this->timeline)(true)['events']))->toBe([
        ['merge', '#246 Warehouse filter', 'example-org/payments-api · into main · by merger'],
        ['deploy', 'Fix the fee totals', 'example-org/payments-api · to production'],
        ['failed_build', 'CI #482', 'example-org/payments-api · on main · by pusher'],
    ]);
});

it('caches the timeline for 30 seconds', function () {
    ($this->timeline)();
    ($this->checks)($this->payments, '2026-12-05 11:00', ['Up', 'Down']);

    expect(($this->timeline)()['events'])->toBe([]);

    $this->travel(31)->seconds();
    expect(($this->timeline)()['events'])->toHaveCount(1);
});

it('sends the timeline after the page, with deploys only for people who may see repositories', function () {
    $this->seed(RolePermissionSeeder::class);
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
        'resolv.example/api/v1/feedback*' => Http::response(['data' => []]),
    ]);
    ($this->checks)($this->payments, '2026-12-05 09:00', ['Up', 'Down']);

    $repository = GitHubRepository::create([
        'github_id' => 1, 'name' => 'payments-api', 'full_name' => 'example-org/payments-api',
        'html_url' => 'https://github.com/example-org/payments-api', 'visibility' => 'private', 'default_branch' => 'main',
    ]);
    $this->payments->update(['github_repository_id' => $repository->id]);
    GitHubDeploy::create([
        'github_repository_id' => $repository->id, 'source' => GitHubDeploy::SOURCE_RELEASE, 'source_id' => 'v2.4.1',
        'name' => 'v2.4.1', 'ref' => 'v2.4.1', 'sha' => str_repeat('b', 40),
        'html_url' => 'https://github.com/releases/v2.4.1', 'deployed_at' => '2026-12-05 09:10:00',
    ]);

    $admin = tap(User::factory()->create())->assignRole('admin');
    $this->actingAs($admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('timeline')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('timeline.events.0.title', 'v2.4.1')
                ->where('timeline.events.1.title', 'Payments API went down')));

    // A manager given the Ops Board, but not the repositories.
    Role::findByName('manager')->givePermissionTo(Permission::ViewOpsBoard->value);
    $viewer = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($viewer)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('timeline.events', 1)
                ->where('timeline.events.0.title', 'Payments API went down')));
});

it('tags each event with its system environment, and the tiles too', function () {
    $stage = MonitoredSystem::factory()->create(['name' => 'Stage API', 'is_active' => true, 'env_type' => 'Staging', 'resolv_application_slug' => 'stage-api']);
    ($this->checks)($stage, '2026-12-05 09:00', ['Up', 'Down']);
    ($this->checks)($this->payments, '2026-12-05 10:00', ['Up', 'Down']);
    $this->ticketEvents = [
        ['type' => 'opened', 'at' => '2026-12-05T11:00:00+02:00', 'reference_id' => 'TKT-1', 'subject' => 'Slow', 'application' => ['slug' => 'stage-api', 'name' => 'Stage API'], 'actor' => null, 'from' => null, 'to' => 'low', 'url' => null],
    ];

    expect(array_map(fn ($e) => [$e['title'], $e['environment']], ($this->timeline)()['events']))->toBe([
        ['TKT-1 opened: Slow', 'Staging'],
        ['Payments API went down', 'Production'],
        ['Stage API went down', 'Staging'],
    ]);

    expect(collect(app(OpsBoardService::class)->board([])['systems'])->pluck('environment', 'name')->all())
        ->toBe(['Payments API' => 'Production', 'Stage API' => 'Staging']);
});
