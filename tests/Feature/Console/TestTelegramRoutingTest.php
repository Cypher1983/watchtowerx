<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Models\Alert;
use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Models\MonitoredSystem;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $make = fn (string $name, bool $active = true) => TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => $active]);
    $make('General Support');
    $this->sasol = $make('Sasol');
    $server = $make('Server');
    $make('Watchtower Testing', active: false);
    ConfigService::set('monitoring_telegram_config_id', $server->id);

    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false]);
    $this->agent = MonitoredSystem::factory()->create(['is_active' => true, 'http_checks_enabled' => false, 'enable_beaconx_monitoring' => true]);

    $mailbox = EmailMailbox::create([
        'name' => 'RA Support', 'host' => '93.184.216.34', 'port' => 993, 'encryption' => 'ssl',
        'username' => 'ra@example.com', 'password' => 'secret', 'folder' => 'INBOX', 'mark_as_seen' => false, 'is_active' => true,
    ]);
    EmailRoutingRule::create([
        'email_mailbox_id' => $mailbox->id, 'name' => 'Request Approval', 'priority' => 1, 'match_mode' => 'all',
        'telegram_config_id' => $this->sasol->id, 'message_template' => '{subject}', 'is_active' => true,
    ]);
});

it('sends one marked test per active channel and per alert type, to the channel each would use', function () {
    $sent = [];
    $this->partialMock(TelegramService::class, function ($mock) use (&$sent) {
        $mock->shouldReceive('sendMessageByConfig')->andReturnUsing(function ($channel, $message) use (&$sent) {
            $sent[] = [$channel, $message];

            return ['success' => true];
        });
    });

    $this->artisan('telegram:test-routing')->assertSuccessful();

    expect(array_column($sent, 0))->toBe(['General Support', 'Sasol', 'Server', ...array_fill(0, count(TelegramAlertType::cases()), 'Server'), 'Sasol'])
        ->and(collect($sent)->every(fn ($s) => str_contains($s[1], 'TEST — please ignore')))->toBeTrue()
        ->and(collect($sent)->contains(fn ($s) => str_contains($s[1], 'Beacon Silent Alert')))->toBeTrue()
        ->and(Alert::count())->toBe(0);
});

it('lists the targets without sending on a dry run', function () {
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::Resources, 'telegram_config_id' => $this->sasol->id]);
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::CronSuccesses, 'is_off' => true]);
    $this->partialMock(TelegramService::class, fn ($mock) => $mock->shouldNotReceive('sendMessageByConfig'));

    $this->artisan('telegram:test-routing --dry-run')
        ->expectsTable(['Test', 'Channel', 'Result'], [
            ['Channel check', 'General Support', 'not sent (dry run)'],
            ['Channel check', 'Sasol', 'not sent (dry run)'],
            ['Channel check', 'Server', 'not sent (dry run)'],
            ['🚨 Site Down Alert', 'Server', 'not sent (dry run)'],
            ['⏳ Expiry Warning', 'Server', 'not sent (dry run)'],
            ['📡 Beacon Silent Alert', 'Server', 'not sent (dry run)'],
            ['📈 Resource Threshold Alert', 'Sasol', 'not sent (dry run)'],
            ['🗄️ Queue and Database Alert', 'Server', 'not sent (dry run)'],
            ['⏰ Cron Job Alert', 'Server', 'not sent (dry run)'],
            ['✅ Cron Job Succeeded', '— none —', 'off, not sent'],
            ['Daily digest', 'Server', 'not sent (dry run)'],
            ['Security findings', 'Server', 'not sent (dry run)'],
            ['WatchTowerX\'s own health', 'Server', 'not sent (dry run)'],
            ['📧 Email rule "Request Approval" (RA Support)', 'Sasol', 'not sent (dry run)'],
        ])
        ->assertSuccessful();
});

it('fails when a test message could not be delivered', function () {
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->andReturn(['success' => false, 'error' => 'Bad Gateway']));

    $this->artisan('telegram:test-routing')->assertFailed();
});
