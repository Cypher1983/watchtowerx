<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml); quiet hours are wall-clock times there.
    $this->travelTo('2026-12-13 23:30:00');
    AlertPolicy::clearCache();
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 501]])]);

    $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Portal', 'url' => 'https://portal.example.com', 'telegram_config_id' => $channel->id, 'env_type' => 'Production',
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 23:00:00',
    ]);
});

function quietHours(?string $from, ?string $until, string $environment = 'Production'): void
{
    EnvironmentAlertPolicy::where('environment', $environment)->update(['quiet_from' => $from, 'quiet_until' => $until]);
    AlertPolicy::clearCache();
}

/** @return list<bool> whether each message went out without a sound */
function silentFlags(): array
{
    return Http::recorded()->map(fn ($pair) => ($pair[0]->data()['disable_notification'] ?? false) === true)->values()->all();
}

it('is quiet inside a window that crosses midnight and not outside it', function (string $time, bool $quiet) {
    quietHours('22:00', '06:00');
    $this->travelTo("2026-12-13 {$time}");

    expect(app(AlertPolicy::class)->silent($this->site))->toBe($quiet);
})->with([
    'late evening' => ['23:30:00', true],
    'early morning' => ['05:59:00', true],
    'at the end' => ['06:00:00', false],
    'afternoon' => ['14:00:00', false],
]);

it('is quiet inside a same-day window', function () {
    quietHours('12:00', '14:00');
    $this->travelTo('2026-12-13 13:00:00');

    expect(app(AlertPolicy::class)->silent($this->site))->toBeTrue();
});

it('never silences a critical alert, nor without quiet hours', function () {
    quietHours('22:00', '06:00');
    expect(app(AlertPolicy::class)->silent($this->site, critical: true))->toBeFalse();

    quietHours(null, null);
    expect(app(AlertPolicy::class)->silent($this->site))->toBeFalse();
});

it('follows the system\'s own environment', function () {
    quietHours('22:00', '06:00', 'Staging');

    expect(app(AlertPolicy::class)->silent($this->site))->toBeFalse()
        ->and(app(AlertPolicy::class)->silent(MonitoredSystem::factory()->create(['env_type' => 'Staging'])))->toBeTrue();
});

it('rings for the first down alert but sends the reminder quietly', function () {
    quietHours('22:00', '06:00');

    app()->call([new SendSiteDownAlertJob($this->site, false, []), 'handle']);
    $this->travel(15)->minutes();
    app()->call([new SendSiteDownAlertJob($this->site, true, []), 'handle']);

    expect(silentFlags())->toBe([false, true]);
});

it('sends the recovery quietly in quiet hours, with a sound outside them', function () {
    quietHours('22:00', '06:00');
    $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    app()->call([new SendSiteUpAlertJob($this->site->fresh(), 120, 200, []), 'handle']);
    $this->travelTo('2026-12-14 09:00:00');
    app()->call([new SendSiteUpAlertJob($this->site->fresh(), 120, 200, []), 'handle']);

    expect(silentFlags())->toBe([true, false]);
});

describe('setting quiet hours', function () {
    beforeEach(function () {
        $this->seed(RolePermissionSeeder::class);
        $this->admin = tap(User::factory()->create())->assignRole('admin');
    });

    function saveQuiet(array $times)
    {
        return test()->actingAs(test()->admin)->patch(route('settings.update-environment-alert-policy', 'Production'), [
            'telegram' => true, 'email' => true, 'sound' => true, ...$times,
        ]);
    }

    it('saves both times and shows them in Settings', function () {
        saveQuiet(['quiet_from' => '22:00', 'quiet_until' => '06:00'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('settings.index'))
            ->assertInertia(fn ($page) => $page
                ->where('environmentAlertPolicies.0.quiet_from', '22:00')
                ->where('environmentAlertPolicies.0.quiet_until', '06:00'));
    });

    it('needs both times or neither, and two different ones', function () {
        saveQuiet(['quiet_from' => '22:00', 'quiet_until' => null])->assertSessionHasErrors('quiet_until');
        saveQuiet(['quiet_from' => '22:00', 'quiet_until' => '22:00'])->assertSessionHasErrors('quiet_until');
        saveQuiet(['quiet_from' => '25:00', 'quiet_until' => '06:00'])->assertSessionHasErrors('quiet_from');
    });

    it('clears them, and leaves them alone when only the switches change', function () {
        saveQuiet(['quiet_from' => '22:00', 'quiet_until' => '06:00']);
        saveQuiet([]);
        expect(EnvironmentAlertPolicy::where('environment', 'Production')->sole()->quiet_from)->toStartWith('22:00');

        saveQuiet(['quiet_from' => null, 'quiet_until' => null])->assertSessionHasNoErrors();
        expect(EnvironmentAlertPolicy::where('environment', 'Production')->sole()->quiet_from)->toBeNull();
    });
});
