<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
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
