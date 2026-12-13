<?php

declare(strict_types=1);

use App\Models\GitHubRepository;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('gives the site header its server, ISP, repository and open outage ticket', function () {
    $repository = GitHubRepository::create([
        'github_id' => 4242,
        'name' => 'shop',
        'full_name' => 'example-org/shop',
        'html_url' => 'https://github.com/example-org/shop',
        'visibility' => 'private',
        'default_branch' => 'main',
    ]);
    $site = MonitoredSystem::factory()->create([
        'server_id' => Server::factory()->create(['name' => 'web-01'])->id,
        'isp_id' => Isp::factory()->create()->id,
        'github_repository_id' => $repository->id,
    ]);
    $ticket = fn (array $attributes) => ResolvOutageTicket::create([
        'monitored_system_id' => $site->id,
        'application_slug' => 'shop',
        'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => now()->subHours(3),
        ...$attributes,
    ]);
    $ticket(['reference_id' => 'TCK-1', 'ticket_url' => 'https://resolv.example.test/t/1', 'recovered_at' => now()->subHours(2)]);
    $ticket(['reference_id' => 'TCK-2', 'ticket_url' => 'https://resolv.example.test/t/2']);

    $this->actingAs($this->admin)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.server.name', 'web-01')
            ->where('site.isp.id', $site->isp_id)
            ->where('site.github_repository.full_name', 'example-org/shop')
            ->where('site.open_ticket', ['reference_id' => 'TCK-2', 'ticket_url' => 'https://resolv.example.test/t/2', 'status' => 'opened']));
});

it('leaves the links out when the site has none of them, and says a ticket is still opening', function () {
    $site = MonitoredSystem::factory()->create(['server_id' => null, 'isp_id' => null]);
    ResolvOutageTicket::create([
        'monitored_system_id' => $site->id,
        'application_slug' => 'shop',
        'status' => ResolvOutageTicket::STATUS_PENDING,
        'down_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($this->admin)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.server', null)
            ->where('site.isp', null)
            ->where('site.github_repository', null)
            ->where('site.open_ticket', ['reference_id' => null, 'ticket_url' => null, 'status' => 'pending']));
});
