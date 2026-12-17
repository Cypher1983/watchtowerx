<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
