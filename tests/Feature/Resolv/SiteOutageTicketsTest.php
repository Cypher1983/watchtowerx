<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('resolv_integration', true);

    $this->site = MonitoredSystem::factory()->create(['name' => 'Shop', 'resolv_application_slug' => 'shop']);
    $this->web = MonitoredSystem::factory()->create(['name' => 'Web']);
    $shared = $this->web->resolvOutageTickets()->create([
        'application_slug' => 'web', 'status' => ResolvOutageTicket::STATUS_OPENED, 'down_at' => now()->subDays(2),
        'reference_id' => 'TKT-7', 'ticket_url' => 'https://resolv.example/t/7',
    ]);
    $this->site->resolvOutageTickets()->create([
        'grouped_into_id' => $shared->id, 'application_slug' => 'shop', 'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => now()->subDays(2), 'recovered_at' => now()->subDays(2)->addMinutes(65),
        'reference_id' => 'TKT-7', 'ticket_url' => 'https://resolv.example/t/7', 'recovery_posted_at' => now()->subDays(2)->addMinutes(66),
    ]);
    $this->failed = $this->site->resolvOutageTickets()->create([
        'application_slug' => 'shop', 'status' => ResolvOutageTicket::STATUS_FAILED, 'down_at' => now()->subMinutes(5),
        'last_error' => 'Resolv refused the ticket: unknown application.',
    ]);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('lists the site\'s outage tickets newest first, with what became of each', function () {
    $this->actingAs($this->admin)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (Assert $page) => $page
            ->has('outageTickets', 2)
            ->where('outageTickets.0.id', $this->failed->id)
            ->where('outageTickets.0.state', 'failed')
            ->where('outageTickets.0.last_error', 'Resolv refused the ticket: unknown application.')
            ->where('outageTickets.0.needs_attention', true)
            ->where('outageTickets.0.retry', ResolvOutageTicket::RETRY_OPEN)
            ->where('outageTickets.1.state', 'grouped')
            ->where('outageTickets.1.grouped_into', ['site' => 'Web', 'reference_id' => 'TKT-7', 'ticket_url' => 'https://resolv.example/t/7'])
            ->where('outageTickets.1.needs_attention', false)
            ->where('outageTickets.1.retry', null)
            ->where('site.open_ticket.status', 'failed'));
});

it('offers Retry only to those who may change the site, while the integration is on', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (Assert $page) => $page->where('outageTickets.0.retry', null));

    ConfigService::set('resolv_integration', false);
    $this->actingAs($this->admin)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (Assert $page) => $page->where('outageTickets.0.state', 'failed')->where('outageTickets.0.retry', null));
});

it('lists nothing for a site that never had a ticket', function () {
    $quiet = MonitoredSystem::factory()->create();

    $this->actingAs($this->admin)->get(route('monitored-sites.show', $quiet))
        ->assertInertia(fn (Assert $page) => $page->where('outageTickets', []));
});
