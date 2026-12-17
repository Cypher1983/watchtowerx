<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('keeps an ISP notification with its ISP and site, and counts it as site history', function () {
    $isp = Isp::factory()->create();
    $site = MonitoredSystem::factory()->create(['isp_id' => $isp->id]);

    $notification = IspNotification::create([
        'isp_id' => $isp->id,
        'monitored_system_id' => $site->id,
        'outage_started_at' => now(),
        'channel' => IspNotification::CHANNEL_MAIL_APP,
        'status' => IspNotification::STATUS_DRAFTED,
        'to_email' => 'support@isp.example',
        'cc' => ['noc@isp.example'],
        'subject' => 'Service outage',
    ]);

    $isp->delete();
    $site->delete();

    expect($notification->fresh()->isp->is($isp))->toBeTrue()
        ->and($notification->fresh()->monitoredSystem->is($site))->toBeTrue()
        ->and($notification->fresh()->cc)->toBe(['noc@isp.example'])
        ->and($isp->notifications()->count())->toBe(1)
        ->and($site->historyCounts())->toHaveKey('ISP notifications', 1);
});

it('refuses to permanently delete an ISP with outage email history', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $isp = Isp::factory()->create(['name' => 'Fibre Co']);
    IspNotification::create([
        'isp_id' => $isp->id, 'channel' => IspNotification::CHANNEL_MAIL_APP, 'status' => IspNotification::STATUS_DRAFTED,
        'to_email' => 'support@fibre.co', 'subject' => 'Service outage',
    ]);
    $isp->delete();

    $this->actingAs($admin)->from('/isps')->delete("/isps/{$isp->id}/force-delete")
        ->assertRedirect('/isps')
        ->assertSessionHasErrors(['force_delete' => '"Fibre Co" cannot be permanently deleted because it has outage email history (1 ISP notifications). It remains soft-deleted and can be restored.']);

    $this->assertSoftDeleted('isps', ['id' => $isp->id]);
});

it('still permanently deletes an ISP without outage email history', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $isp = Isp::factory()->create();
    $isp->delete();

    $this->actingAs($admin)->delete("/isps/{$isp->id}/force-delete")->assertRedirectToRoute('isps.index');

    $this->assertDatabaseMissing('isps', ['id' => $isp->id]);
});

it('lists an ISP\'s outage emails newest first on its page, with this month\'s count', function () {
    $this->seed(RolePermissionSeeder::class);
    $isp = Isp::factory()->create();
    $site = MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'name' => 'Head Office']);
    $notify = fn (string $subject) => IspNotification::create([
        'isp_id' => $isp->id, 'monitored_system_id' => $site->id,
        'channel' => IspNotification::CHANNEL_MAIL_APP, 'status' => IspNotification::STATUS_DRAFTED,
        'to_email' => 'support@fibre.co', 'cc' => ['noc@fibre.co'], 'subject' => $subject, 'body' => "Site: Head Office\r\nURL: https://x",
    ]);
    $this->travelTo(now()->startOfMonth()->subDay());
    $notify('Last month');
    $this->travelBack();
    $notify('This month');
    IspNotification::create([
        'isp_id' => Isp::factory()->create()->id, 'channel' => IspNotification::CHANNEL_MAIL_APP,
        'status' => IspNotification::STATUS_DRAFTED, 'to_email' => 'other@isp.example', 'subject' => 'Another ISP',
    ]);

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('isps.show', $isp))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notifications.total', 2)
            ->where('notifications.this_month', 1)
            ->where('notifications.items.0.subject', 'This month')
            ->where('notifications.items.0.site', ['id' => $site->id, 'name' => 'Head Office', 'deleted' => false])
            ->where('notifications.items.0.channel_label', 'Opened in a mail app')
            ->where('notifications.items.0.cc', ['noc@fibre.co'])
            ->where('notifications.items.1.subject', 'Last month'));
});

it('lists every site of an email about several, with their server', function () {
    $this->seed(RolePermissionSeeder::class);
    $isp = Isp::factory()->create();
    $server = Server::factory()->create(['name' => 'web-01']);
    $portal = MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'server_id' => $server->id, 'name' => 'Portal']);
    $shop = MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'server_id' => $server->id, 'name' => 'Shop']);
    $notification = IspNotification::create([
        'isp_id' => $isp->id, 'server_id' => $server->id,
        'channel' => IspNotification::CHANNEL_APP, 'status' => IspNotification::STATUS_SENT,
        'to_email' => 'support@fibre.co', 'subject' => 'Service outage – 2 sites on web-01',
    ]);
    $notification->sites()->attach([$portal->id => ['outage_started_at' => null], $shop->id => ['outage_started_at' => null]]);
    $shop->delete();

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('isps.show', $isp))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('notifications.items.0.site', null)
            ->where('notifications.items.0.server', 'web-01')
            ->where('notifications.items.0.sites', [
                ['id' => $portal->id, 'name' => 'Portal', 'deleted' => false],
                ['id' => $shop->id, 'name' => 'Shop', 'deleted' => true],
            ]));
});
