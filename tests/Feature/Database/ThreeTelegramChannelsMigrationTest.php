<?php

declare(strict_types=1);

use App\Models\EmailMailbox;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function channelsMigration(): object
{
    return require database_path('migrations/2026_11_22_000002_route_alerts_to_the_three_telegram_channels.php');
}

function mailboxNamed(string $name, bool $active): EmailMailbox
{
    return EmailMailbox::create([
        'name' => $name, 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl',
        'username' => 'box@example.com', 'password' => 'secret', 'folder' => 'INBOX',
        'mark_as_seen' => false, 'is_active' => $active,
    ]);
}

beforeEach(function () {
    // The production channels and mailboxes as they were before the change.
    foreach ([['support', true], ['sanral', false], ['sasol', false], ['Watchtower Testing', true], ['Server & Site Monitoring', true]] as [$name, $active]) {
        TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => $active]);
    }
    $this->raSupport = mailboxNamed('RA Support', false);
    $this->iTechnologies = mailboxNamed('i-Technologies', true);
    $this->consulteaze = MonitoredSystem::factory()->create(['telegram_config_id' => TelegramConfig::where('name', 'support')->value('id')]);
});

it('leaves exactly General Support, Sasol and Server active, with Server for site and server alerts', function () {
    channelsMigration()->up();

    expect(TelegramConfig::active()->orderBy('name')->pluck('name')->all())->toBe(['General Support', 'Sasol', 'Server'])
        ->and(ConfigService::get('monitoring_telegram_config_id'))->toBe(TelegramConfig::where('name', 'Server')->value('id'))
        ->and($this->consulteaze->fresh()->telegram_config_id)->toBeNull()
        ->and($this->raSupport->fresh()->is_active)->toBeTrue()
        ->and($this->iTechnologies->fresh()->is_active)->toBeFalse();
});

it('changes nothing more when run twice', function () {
    channelsMigration()->up();
    channelsMigration()->up();

    expect(TelegramConfig::orderBy('id')->pluck('name')->all())
        ->toBe(['General Support', 'sanral', 'Sasol', 'Watchtower Testing', 'Server']);
});

it('restores the channel names and switches on rollback', function () {
    channelsMigration()->up();
    channelsMigration()->down();

    expect(TelegramConfig::active()->orderBy('name')->pluck('name')->all())
        ->toBe(['Server & Site Monitoring', 'support', 'Watchtower Testing'])
        ->and(ConfigService::get('monitoring_telegram_config_id'))->toBeNull()
        ->and($this->raSupport->fresh()->is_active)->toBeFalse()
        ->and($this->iTechnologies->fresh()->is_active)->toBeTrue();
});

it('does nothing on a database without those channels', function () {
    TelegramConfig::query()->delete();
    $fresh = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);

    channelsMigration()->up();

    expect(TelegramConfig::pluck('name')->all())->toBe(['Ops'])
        ->and($fresh->fresh()->is_active)->toBeTrue()
        ->and(ConfigService::get('monitoring_telegram_config_id'))->toBeNull();
});
