<?php

declare(strict_types=1);

use App\Jobs\HandleTelegramUpdateJob;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml).
    $this->travelTo('2026-12-13 14:32:00');
    $this->seed(RolePermissionSeeder::class);
    Http::fake([
        'api.telegram.org/bot123:token/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'WatchBot']]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]]),
    ]);

    TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true, 'webhook_connected_at' => now()]);
    $this->viewer = tap(User::factory()->create(['name' => 'Ann', 'telegram_user_id' => 777]))->assignRole('viewer');

    $site = fn (array $attributes) => MonitoredSystem::factory()->create($attributes + ['is_active' => true, 'is_online' => true, 'http_online' => true, 'status' => 'Up']);
    $site(['name' => 'Wiki']);
    $site(['name' => 'Shop', 'is_online' => false, 'http_online' => false, 'status' => 'Down', 'last_downtime_at' => '2026-12-13 14:02:00', 'last_error' => 'Timed out']);
    $site(['name' => 'Portal', 'is_online' => false, 'http_online' => false, 'status' => 'Down', 'last_downtime_at' => '2026-12-13 12:32:00']);
    $site(['name' => 'Docs', 'maintenance_starts_at' => now()->subMinutes(5), 'maintenance_ends_at' => now()->addHour()]);
});

function command(string $text, int $fromId = 777, string $chatType = 'supergroup'): void
{
    HandleTelegramUpdateJob::dispatchSync('Ops', [
        'update_id' => 20,
        'message' => ['message_id' => 33, 'chat' => ['id' => -100, 'type' => $chatType], 'from' => ['id' => $fromId], 'text' => $text],
    ]);
}

/** @return list<string> */
function repliesSent(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'))
        ->map(fn (ClientRequest $request) => $request['text'])
        ->values()->all();
}

it('answers /status with the counts and the sites down, longest first', function () {
    command('/status');

    $reply = repliesSent()[0];
    expect($reply)->toContain('*Down:* 2 of 4')
        ->toContain('*In maintenance:* 1')
        ->toContain('Open the dashboard');
    expect(strpos($reply, '[Portal]'))->toBeLessThan(strpos($reply, '[Shop]'));
    expect($reply)->toContain('· 2 h')->toContain('· 30 min');

    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage')
        && $request['chat_id'] === '-100'
        && $request['reply_parameters']['message_id'] === 33);
});

it('says all is up when nothing is down', function () {
    MonitoredSystem::query()->update(['is_online' => true]);

    command('/status');

    expect(repliesSent()[0])->toContain('All 4 sites are up');
});

it('answers /down with the cause and who acknowledged', function () {
    $shop = MonitoredSystem::where('name', 'Shop')->sole();
    $shop->acknowledgeOutage($this->viewer);

    command('/down');

    expect(repliesSent()[0])
        ->toStartWith('🚨 *2 sites down*')
        ->toContain('[Shop](')
        ->toContain('👀 Ann · Timed out');
});

it('answers a command addressed to this bot and ignores one for another bot', function () {
    command('/down@WatchBot');
    command('/down@SomeOtherBot');

    expect(repliesSent())->toHaveCount(1);
});

it('lists the commands for /help, linked or not', function () {
    command('/help', 999);

    expect(repliesSent()[0])->toContain('/status')->toContain('/down')->toContain('/help');
});

it('asks an unlinked sender to link first', function () {
    command('/status', 999);

    expect(repliesSent()[0])->toContain('Link your Telegram account')->not->toContain('Shop');
});

it('refuses a linked user who may not view sites', function () {
    $this->viewer->syncRoles([]);

    command('/status');

    expect(repliesSent()[0])->toBe('You may not view sites in WatchTowerX\\.');
});

it('ignores other text and commands it does not have', function () {
    command('hello there');
    command('/reboot');

    expect(repliesSent())->toBe([]);
});

it('does not take a link token in a group', function () {
    command('/start sometoken');

    expect(repliesSent())->toBe([]);
});
