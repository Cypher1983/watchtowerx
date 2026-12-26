<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Jobs\SendSiteDownAlertJob;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function channel(string $name, bool $active = true): TelegramConfig
{
    return TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => $active]);
}

// The Monitoring card saves all its fields together; only the channel changes here.
function monitoringCard(?int $channelId): array
{
    return [
        'monitoring_telegram_config_id' => $channelId,
        'url_monitor_timeout_seconds' => 15,
        'beacon_silence_threshold_minutes' => 5,
        'resource_alert_thresholds' => [50, 75, 90],
    ];
}

beforeEach(function () {
    $this->server = channel('Server');
    ConfigService::set('monitoring_telegram_config_id', $this->server->id);
});

it('sends a site without its own channel to the monitoring alerts channel', function () {
    $site = MonitoredSystem::factory()->create(['telegram_config_id' => null]);

    expect(app(AlertChannelResolver::class)->nameFor($site, TelegramAlertType::Outages))->toBe('Server');
});

it('lets a site name its own channel, unless that channel is inactive', function () {
    $own = MonitoredSystem::factory()->create(['telegram_config_id' => channel('Sasol')->id]);
    $retired = MonitoredSystem::factory()->create(['telegram_config_id' => channel('sanral', active: false)->id]);

    expect(app(AlertChannelResolver::class)->nameFor($own, TelegramAlertType::Outages))->toBe('Sasol')
        ->and(app(AlertChannelResolver::class)->nameFor($retired, TelegramAlertType::Outages))->toBe('Server');
});

it('has no channel when the monitoring alerts channel is unset or inactive', function () {
    $site = MonitoredSystem::factory()->create(['telegram_config_id' => null]);

    $this->server->update(['is_active' => false]);
    expect(app(AlertChannelResolver::class)->nameFor($site, TelegramAlertType::Outages))->toBeNull();

    ConfigService::set('monitoring_telegram_config_id', null);
    expect(app(AlertChannelResolver::class)->nameFor($site, TelegramAlertType::Outages))->toBeNull();
});

it('sends a site down alert to the Server channel', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $site = MonitoredSystem::factory()->create([
        'telegram_config_id' => null, 'is_active' => true, 'http_online' => false, 'is_online' => false,
    ]);
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()->withArgs(fn ($channel) => $channel === 'Server')
        ->andReturn(['success' => true]));
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

    app()->call([new SendSiteDownAlertJob($site, false, []), 'handle']);
});

it('lets admins choose the monitoring alerts channel, active channels only', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $support = channel('General Support');
    $retired = channel('Watchtower Testing', active: false);

    $this->actingAs($admin)->patch(route('settings.update-monitoring'), monitoringCard($support->id))
        ->assertSessionHasNoErrors();
    expect(ConfigService::get('monitoring_telegram_config_id'))->toBe($support->id);

    $this->actingAs($admin)->patch(route('settings.update-monitoring'), monitoringCard($retired->id))
        ->assertSessionHasErrors('monitoring_telegram_config_id');

    $this->actingAs($admin)->patch(route('settings.update-monitoring'), monitoringCard(null))
        ->assertSessionHasNoErrors();
    expect(ConfigService::get('monitoring_telegram_config_id'))->toBeNull();
});

it('keeps the monitoring alerts channel for admins only', function () {
    $this->seed(RolePermissionSeeder::class);
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->patch(route('settings.update-monitoring'), monitoringCard(null))
        ->assertForbidden();
    expect(ConfigService::get('monitoring_telegram_config_id'))->toBe($this->server->id);
});
