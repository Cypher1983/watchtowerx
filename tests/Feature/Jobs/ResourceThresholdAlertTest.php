<?php

declare(strict_types=1);

use App\Jobs\SendResourceThresholdAlertJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', false);
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->andReturn(['success' => true]));

    $this->server = MonitoredSystem::factory()->create([
        'is_active' => true, 'beacon_alerts_enabled' => true, 'resource_alert_thresholds' => [75, 90],
    ]);
});

/** Run one beacon's threshold check per CPU reading; returns the alert messages raised. */
function cpuReadings(MonitoredSystem $server, float ...$readings): array
{
    foreach ($readings as $cpu) {
        dispatch_sync(new SendResourceThresholdAlertJob($server, ['cpu' => $cpu, 'ram' => 10, 'disk' => 10]));
    }

    return Alert::where('system_id', $server->id)->orderBy('id')->pluck('message')->all();
}

it('alerts once for a CPU bouncing around a threshold', function () {
    expect(cpuReadings($this->server, 95, 100, 85, 100, 82, 99))
        ->toBe(['Resource threshold crossed: CPU 95% > 90%']);
});

it('re-arms only after the metric falls well below the threshold, and then respects the cooldown', function () {
    cpuReadings($this->server, 95, 70); // 70 is far enough below 75 and 90 to re-arm both

    expect(cpuReadings($this->server, 95))->toHaveCount(1); // still in the hour's cooldown

    $this->travel(61)->minutes();

    expect(cpuReadings($this->server, 70, 95))->toHaveCount(2);
});

it('reports only the highest threshold and does not alert the lower one on the way down', function () {
    expect(cpuReadings($this->server, 100, 80))
        ->toBe(['Resource threshold crossed: CPU 100% > 90%']);
});

it('alerts once per server for CPU and RAM, which every app on it reports', function () {
    $host = Server::factory()->create(['name' => 'web-01']);
    $this->server->update(['server_id' => $host->id]);
    $neighbour = MonitoredSystem::factory()->create([
        'is_active' => true, 'beacon_alerts_enabled' => true, 'resource_alert_thresholds' => [75, 90], 'server_id' => $host->id,
    ]);

    $messages = [];
    $this->partialMock(TelegramService::class, function ($mock) use (&$messages) {
        $mock->shouldReceive('sendMessageByConfig')->andReturnUsing(function ($config, string $message) use (&$messages) {
            $messages[] = $message;

            return ['success' => true];
        });
    });

    dispatch_sync(new SendResourceThresholdAlertJob($this->server->fresh(), ['cpu' => 95, 'ram' => 95, 'disk' => 10]));
    dispatch_sync(new SendResourceThresholdAlertJob($neighbour, ['cpu' => 96, 'ram' => 95, 'disk' => 10]));

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('*Server*: web\-01')
        ->and($messages[0])->toContain('*Reported by*: '.app(TelegramService::class)->escapeMarkdownV2($this->server->name))
        ->and(Alert::where('system_id', $neighbour->id)->exists())->toBeFalse();
});

it('alerts per app for disk, the volume each app reports', function () {
    $host = Server::factory()->create();
    $this->server->update(['server_id' => $host->id]);
    $neighbour = MonitoredSystem::factory()->create([
        'is_active' => true, 'beacon_alerts_enabled' => true, 'resource_alert_thresholds' => [75, 90], 'server_id' => $host->id,
    ]);

    dispatch_sync(new SendResourceThresholdAlertJob($this->server->fresh(), ['cpu' => 10, 'ram' => 10, 'disk' => 95]));
    dispatch_sync(new SendResourceThresholdAlertJob($neighbour, ['cpu' => 10, 'ram' => 10, 'disk' => 95]));

    expect(Alert::whereIn('system_id', [$this->server->id, $neighbour->id])->pluck('message')->all())
        ->toBe(['Resource threshold crossed: Disk 95% > 90%', 'Resource threshold crossed: Disk 95% > 90%']);
});
