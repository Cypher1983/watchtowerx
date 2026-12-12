<?php

declare(strict_types=1);

use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::setMany([
        'monitoring_telegram_config_id' => null,
        'url_monitor_timeout_seconds' => 15,
        'beacon_silence_threshold_minutes' => 5,
        'resource_alert_thresholds' => [50, 75, 90],
    ]);
});

function monitoringSettings(array $overrides = []): array
{
    return array_merge([
        'monitoring_telegram_config_id' => null,
        'url_monitor_timeout_seconds' => 20,
        'beacon_silence_threshold_minutes' => 8,
        'resource_alert_thresholds' => [95, 60, 60],
    ], $overrides);
}

it('saves the whole Monitoring card in one request', function () {
    $channel = TelegramConfig::create(['name' => 'Support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);

    $this->actingAs($this->admin)
        ->patch(route('settings.update-monitoring'), monitoringSettings(['monitoring_telegram_config_id' => $channel->id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(ConfigService::get('monitoring_telegram_config_id'))->toBe($channel->id)
        ->and(ConfigService::get('url_monitor_timeout_seconds'))->toBe(20)
        ->and(ConfigService::get('beacon_silence_threshold_minutes'))->toBe(8)
        ->and(ConfigService::get('resource_alert_thresholds'))->toBe([60, 95]);
});

it('saves nothing when one field is invalid', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update-monitoring'), monitoringSettings(['beacon_silence_threshold_minutes' => 61]))
        ->assertSessionHasErrors('beacon_silence_threshold_minutes');

    expect(ConfigService::get('url_monitor_timeout_seconds'))->toBe(15)
        ->and(ConfigService::get('resource_alert_thresholds'))->toBe([50, 75, 90]);
});

it('only offers active Telegram channels', function () {
    $retired = TelegramConfig::create(['name' => 'Retired', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => false]);

    $this->actingAs($this->admin)
        ->patch(route('settings.update-monitoring'), monitoringSettings(['monitoring_telegram_config_id' => $retired->id]))
        ->assertSessionHasErrors('monitoring_telegram_config_id');
});

it('needs at least one resource alert level', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.update-monitoring'), monitoringSettings(['resource_alert_thresholds' => []]))
        ->assertSessionHasErrors('resource_alert_thresholds');
});

it('is for users who may change system settings', function () {
    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->patch(route('settings.update-monitoring'), monitoringSettings())
        ->assertForbidden();

    expect(ConfigService::get('url_monitor_timeout_seconds'))->toBe(15);
});
