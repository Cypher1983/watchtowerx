<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    // Down for a while, last alerted over 30 minutes ago: the next check is a reminder.
    $this->site = MonitoredSystem::factory()->create([
        'is_active' => true,
        'is_online' => false,
        'status' => 'Down',
        'consecutive_failures' => 10,
        'last_downtime_at' => now()->subHour(),
        'last_alert_sent_at' => now()->subMinutes(31),
    ]);
});

function runDownAlert(MonitoredSystem $site): void
{
    (fn () => $this->sendDownAlert($site))->call(app(UrlMonitorService::class));
}

it('still sends the down reminder when nobody has acknowledged', function () {
    runDownAlert($this->site);

    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});

it('skips the down reminder once the outage is acknowledged', function () {
    $this->site->acknowledgeOutage(User::factory()->create());

    runDownAlert($this->site->fresh());

    Queue::assertNotPushed(SendSiteDownAlertJob::class);
});

it('reminds again for a new outage after an acknowledged one', function () {
    $this->site->acknowledgeOutage(User::factory()->create());
    $this->site->forceFill(['last_downtime_at' => now()->addMinute()])->save();
    $this->travel(2)->minutes();

    runDownAlert($this->site->fresh());

    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});
