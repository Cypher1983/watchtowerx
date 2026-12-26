<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    AlertPolicy::clearCache();
});

it('shows each environment\'s channels in Settings', function () {
    $this->actingAs($this->admin)->get(route('settings.index'))
        ->assertInertia(fn (Assert $page) => $page->where('environmentAlertPolicies', [
            ['environment' => 'Production', 'telegram' => true, 'email' => true, 'sound' => true, 'isp_email' => false, 'telegram_config_id' => null, 'quiet_from' => null, 'quiet_until' => null, 'escalate_after_minutes' => null],
            ['environment' => 'Staging', 'telegram' => false, 'email' => true, 'sound' => false, 'isp_email' => false, 'telegram_config_id' => null, 'quiet_from' => null, 'quiet_until' => null, 'escalate_after_minutes' => null],
            ['environment' => 'Development', 'telegram' => false, 'email' => true, 'sound' => false, 'isp_email' => false, 'telegram_config_id' => null, 'quiet_from' => null, 'quiet_until' => null, 'escalate_after_minutes' => null],
        ]));
});

it('switches an environment\'s channels and alerts by them at once', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $staging = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
    expect(app(AlertPolicy::class)->telegram($staging))->toBeFalse();

    $this->actingAs($this->admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), ['telegram' => true, 'email' => true, 'sound' => false])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->telegram)->toBeTrue()
        ->and(app(AlertPolicy::class)->telegram($staging))->toBeTrue();
});

it('refuses an unknown environment or a missing channel', function () {
    $this->actingAs($this->admin)
        ->patch('/settings/environment-alerts/Testing', ['telegram' => true, 'email' => true, 'sound' => true])
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), ['telegram' => true])
        ->assertSessionHasErrors(['email', 'sound']);
});

it('lets only those who may change system settings switch them', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('settings.update-environment-alert-policy', 'Production'), ['telegram' => false, 'email' => false, 'sound' => false])
        ->assertForbidden();

    AlertPolicy::clearCache();
    expect(app(AlertPolicy::class)->all()[0])->toMatchArray(['environment' => 'Production', 'telegram' => true]);
});

describe('an environment\'s Telegram channel', function () {
    beforeEach(function () {
        $channel = fn (string $name, bool $active = true) => TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => $active]);
        $this->server = $channel('Server');
        $this->dev = $channel('Dev');
        $this->own = $channel('Own');
        ConfigService::set('monitoring_telegram_config_id', $this->server->id);
    });

    function pickChannel(string $environment, ?int $channelId)
    {
        return test()->actingAs(test()->admin)->patch(route('settings.update-environment-alert-policy', $environment), [
            'telegram' => true, 'email' => true, 'sound' => false, 'telegram_config_id' => $channelId,
        ]);
    }

    it('sends the environment\'s sites to its channel, a site\'s own channel first', function () {
        pickChannel('Staging', $this->dev->id)->assertSessionHasNoErrors();

        $staging = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
        $stagingOwn = MonitoredSystem::factory()->create(['env_type' => 'Staging', 'telegram_config_id' => $this->own->id]);
        $production = MonitoredSystem::factory()->create(['env_type' => 'Production']);
        $resolver = app(AlertChannelResolver::class);

        expect($resolver->nameFor($staging, TelegramAlertType::Outages))->toBe('Dev')
            ->and($resolver->nameFor($stagingOwn, TelegramAlertType::Outages))->toBe('Own')
            ->and($resolver->nameFor($production, TelegramAlertType::Outages))->toBe('Server');
    });

    it('falls back to the monitoring alerts channel when the environment\'s is turned off', function () {
        pickChannel('Staging', $this->dev->id);
        $this->dev->update(['is_active' => false]);

        expect(app(AlertChannelResolver::class)->nameFor(MonitoredSystem::factory()->create(['env_type' => 'Staging']), TelegramAlertType::Outages))->toBe('Server');
    });

    it('keeps the chosen channel when only the switches change, and clears it with null', function () {
        pickChannel('Staging', $this->dev->id);

        $this->actingAs($this->admin)->patch(route('settings.update-environment-alert-policy', 'Staging'), ['telegram' => true, 'email' => false, 'sound' => false]);
        expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->telegram_config_id)->toBe($this->dev->id);

        pickChannel('Staging', null);
        expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->telegram_config_id)->toBeNull();
    });

    it('refuses an inactive or unknown channel', function () {
        $retired = TelegramConfig::create(['name' => 'Retired', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => false]);

        pickChannel('Staging', $retired->id)->assertSessionHasErrors('telegram_config_id');
        pickChannel('Staging', 99999)->assertSessionHasErrors('telegram_config_id');
    });

    it('puts the environment back on the monitoring alerts channel when its channel is deleted', function () {
        pickChannel('Staging', $this->dev->id);

        $this->dev->delete();

        expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->telegram_config_id)->toBeNull();
    });
});
