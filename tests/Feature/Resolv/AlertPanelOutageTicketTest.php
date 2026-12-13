<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    $this->ticket = fn (MonitoredSystem $system, array $attributes) => ResolvOutageTicket::create([
        'monitored_system_id' => $system->id,
        'application_slug' => 'shop',
        'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => now()->subHour(),
        ...$attributes,
    ]);
});

it('gives each alert its site\'s open outage ticket for those who may change tickets', function () {
    $down = MonitoredSystem::factory()->create(['name' => 'Shop']);
    $recovered = MonitoredSystem::factory()->create(['name' => 'Blog']);
    $opening = MonitoredSystem::factory()->create(['name' => 'Wiki']);
    ($this->ticket)($down, ['reference_id' => 'TCK-1', 'ticket_url' => 'https://resolv.example/t/1', 'recovered_at' => now()->subDay()]);
    ($this->ticket)($down, ['reference_id' => 'TCK-2', 'ticket_url' => 'https://resolv.example/t/2']);
    ($this->ticket)($recovered, ['reference_id' => 'TCK-3', 'ticket_url' => 'https://resolv.example/t/3', 'recovered_at' => now()]);
    ($this->ticket)($opening, ['status' => ResolvOutageTicket::STATUS_PENDING]);
    foreach ([$opening, $recovered, $down, $down] as $system) {
        Alert::create(['system_id' => $system->id, 'alert_type' => 'Critical', 'message' => "{$system->name} down"]);
        $this->travel(1)->minutes();
    }

    $this->actingAs($this->admin)->get(route('recent-alerts'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alerts.0.system.open_ticket', ['reference_id' => 'TCK-2', 'ticket_url' => 'https://resolv.example/t/2'])
            ->where('alerts.1.system.open_ticket', ['reference_id' => 'TCK-2', 'ticket_url' => 'https://resolv.example/t/2'])
            ->where('alerts.2.system.open_ticket', null)
            ->where('alerts.3.system.open_ticket', null));
});

it('leaves the ticket out for those who may not change tickets', function () {
    $site = MonitoredSystem::factory()->create();
    ($this->ticket)($site, ['reference_id' => 'TCK-1', 'ticket_url' => 'https://resolv.example/t/1']);
    Alert::create(['system_id' => $site->id, 'alert_type' => 'Critical', 'message' => 'down']);
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->get(route('recent-alerts'))
        ->assertInertia(fn (Assert $page) => $page->missing('alerts.0.system.open_ticket'));

    Role::findByName('manager')->givePermissionTo(Permission::ManageResolvTickets->value);

    $this->actingAs($manager->fresh())->get(route('recent-alerts'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('alerts.0.system.open_ticket.reference_id', 'TCK-1')
            ->where('auth.user.can.manageResolvTickets', true));
});
