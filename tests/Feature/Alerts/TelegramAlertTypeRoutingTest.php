<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendCronJobAlertJob;
use App\Jobs\SendCronJobSuccessJob;
use App\Jobs\SendCronLimitAlertJob;
use App\Jobs\SendExpiryAlertJob;
use App\Jobs\SendResourceThresholdAlertJob;
use App\Jobs\SendServerBeaconSilentAlertJob;
use App\Jobs\SendServerCronJobAlertJob;
use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendServerUpAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Jobs\SendWorkloadAlertJob;
use App\Models\Alert;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', false);
    AlertPolicy::clearCache();
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

    $this->channel = fn (string $name) => TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
    ConfigService::set('monitoring_telegram_config_id', ($this->channel)('Monitoring')->id);

    $this->sentTo = [];
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')
        ->andReturnUsing(function (?string $config) {
            $this->sentTo[] = $config;

            return ['success' => true];
        }));

    $this->system = fn (array $attributes = []) => MonitoredSystem::factory()->create($attributes + [
        'env_type' => 'Production', 'is_active' => true, 'http_online' => false, 'beacon_online' => false,
        'http_checks_enabled' => false, 'beacon_alerts_enabled' => true, 'resource_alert_thresholds' => [90],
    ]);
});

/**
 * Sends the alert on the default, then to the type's own channel, then with
 * the type off: by then email is off too, and the Alert row must still be there.
 *
 * @param  callable(MonitoredSystem): mixed  $alert
 */
function expectRoutedByType(TelegramAlertType $type, callable $alert, bool $recordsAlert = true): void
{
    $alert((test()->system)());

    $route = TelegramAlertRoute::create(['alert_type' => $type, 'telegram_config_id' => (test()->channel)('Own')->id]);
    $alert((test()->system)());
    expect(test()->sentTo)->toBe(['Monitoring', 'Own']);

    $route->update(['telegram_config_id' => null, 'is_off' => true]);
    $silenced = (test()->system)();
    $alert($silenced);
    expect(test()->sentTo)->toHaveCount(2)
        ->and(Alert::where('system_id', $silenced->id)->exists())->toBe($recordsAlert);
}

it('picks the site\'s own channel, then the type\'s, then the environment\'s, then the monitoring one', function () {
    $resolver = app(AlertChannelResolver::class);
    $own = ($this->system)(['telegram_config_id' => ($this->channel)('Site')->id]);
    $plain = ($this->system)();
    $type = TelegramAlertType::Outages;

    expect($resolver->nameFor($plain, $type))->toBe('Monitoring');

    EnvironmentAlertPolicy::updateOrCreate(['environment' => 'Production'], ['telegram' => true, 'email' => true, 'sound' => true, 'telegram_config_id' => ($this->channel)('Environment')->id]);
    AlertPolicy::clearCache();
    expect($resolver->nameFor($plain, $type))->toBe('Environment');

    $typeChannel = ($this->channel)('Type');
    TelegramAlertRoute::create(['alert_type' => $type, 'telegram_config_id' => $typeChannel->id]);
    expect($resolver->nameFor($plain, $type))->toBe('Type')
        ->and($resolver->nameFor($plain, TelegramAlertType::Resources))->toBe('Environment')
        ->and($resolver->nameFor($own, $type))->toBe('Site');

    $typeChannel->update(['is_active' => false]);
    expect($resolver->nameFor($plain, $type))->toBe('Environment');
});

it('keeps a type that is off from every site, one with its own channel included', function () {
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::Outages, 'is_off' => true]);
    $own = ($this->system)(['telegram_config_id' => ($this->channel)('Site')->id]);
    $policy = app(AlertPolicy::class);

    expect($policy->telegramFor($own, TelegramAlertType::Outages))->toBeFalse()
        ->and($policy->telegramFor($own, TelegramAlertType::Resources))->toBeTrue()
        ->and($policy->telegram($own))->toBeTrue();
});

it('routes site down and up alerts as outages', function () {
    expectRoutedByType(TelegramAlertType::Outages, fn (MonitoredSystem $site) => dispatch_sync(new SendSiteDownAlertJob($site, false, [])));
    $this->sentTo = [];
    TelegramAlertRoute::query()->first()->update(['is_off' => false, 'telegram_config_id' => TelegramConfig::where('name', 'Own')->value('id')]);

    dispatch_sync(new SendSiteUpAlertJob(($this->system)(['http_online' => true]), 120, 200, []));

    expect($this->sentTo)->toBe(['Own']);
});

it('routes several sites on one server as outages', function () {
    expectRoutedByType(TelegramAlertType::Outages, function (MonitoredSystem $site) {
        dispatch_sync(new SendServerDownAlertJob(new Collection([$site, (test()->system)()]), false, [], 'web-01'));
    });
    $this->sentTo = [];

    dispatch_sync(new SendServerUpAlertJob(new Collection([($this->system)(['http_online' => true]), ($this->system)(['http_online' => true])]), [], [], 'web-01'));

    expect($this->sentTo)->toBe([]);
});

it('routes silent agents, one or several on a server', function () {
    expectRoutedByType(TelegramAlertType::BeaconSilent, fn (MonitoredSystem $system) => dispatch_sync(new SendBeaconSilentAlertJob($system, false, [], 2)));
    $this->sentTo = [];
    $pair = fn () => new Collection([($this->system)(), ($this->system)()]);

    dispatch_sync(new SendServerBeaconSilentAlertJob($pair(), false, [], [], 'web-01'));
    expect($this->sentTo)->toBe([]);

    TelegramAlertRoute::query()->first()->update(['is_off' => false, 'telegram_config_id' => TelegramConfig::where('name', 'Own')->value('id')]);
    dispatch_sync(new SendServerBeaconSilentAlertJob($pair(), false, [], [], 'web-01'));
    expect($this->sentTo)->toBe(['Own']);
});

it('routes CPU, RAM and disk alerts', function () {
    expectRoutedByType(TelegramAlertType::Resources, fn (MonitoredSystem $system) => dispatch_sync(new SendResourceThresholdAlertJob($system, ['cpu' => 95, 'ram' => 10, 'disk' => 10])));
});

it('routes database and queue alerts', function () {
    expectRoutedByType(TelegramAlertType::Workload, fn (MonitoredSystem $system) => dispatch_sync(new SendWorkloadAlertJob($system, [
        'database' => ['status' => 'healthy', 'connections_used_pct' => 95], 'pending_jobs' => 0, 'failed_jobs' => 0,
    ])));
});

it('routes cron job problems of one app, a server\'s apps, and past their limits', function (string $job) {
    expectRoutedByType(TelegramAlertType::CronProblems, function (MonitoredSystem $system) use ($job) {
        $cron = $system->cronJobs()->create(['name' => 'backup', 'status' => 'failed', 'started_at' => '2026-12-09 02:00:00', 'last_reported_at' => now()]);

        if ($job === SendServerCronJobAlertJob::class) {
            $system->update(['server_id' => Server::factory()->create()->id]);
        }

        dispatch_sync(match ($job) {
            SendCronJobAlertJob::class => new SendCronJobAlertJob($system, [$cron->id]),
            SendCronLimitAlertJob::class => new SendCronLimitAlertJob($system, [['name' => 'backup', 'description' => 'has not succeeded in time']], []),
            SendServerCronJobAlertJob::class => new SendServerCronJobAlertJob($system->server_id),
        });
    });
})->with([SendCronJobAlertJob::class, SendCronLimitAlertJob::class, SendServerCronJobAlertJob::class]);

it('routes cron job successes, which never record an alert', function () {
    expectRoutedByType(TelegramAlertType::CronSuccesses, function (MonitoredSystem $system) {
        $cron = $system->cronJobs()->create([
            'name' => 'backup', 'status' => 'success', 'notify_on_success' => true, 'last_reported_at' => now(),
            'started_at' => now()->subMinutes(5), 'finished_at' => now()->subMinutes(2), 'duration_ms' => 180_000,
        ]);
        dispatch_sync(new SendCronJobSuccessJob($system, [$cron->id]));
    }, recordsAlert: false);
});

it('routes certificate and domain warnings', function () {
    expectRoutedByType(TelegramAlertType::Expiry, fn (MonitoredSystem $site) => dispatch_sync(new SendExpiryAlertJob($site, [
        ['kind' => 'ssl', 'name' => 'example.com', 'days' => 7, 'expires_at' => now()->addDays(7)->toIso8601String()],
    ])));
});

it('lets an environment choose otherwise than the type does everywhere', function () {
    $resolver = app(AlertChannelResolver::class);
    $policy = app(AlertPolicy::class);
    $type = TelegramAlertType::Outages;
    EnvironmentAlertPolicy::where('environment', 'Staging')->update(['telegram' => true]);
    AlertPolicy::clearCache();
    [$live, $staging, $unset] = [($this->system)(), ($this->system)(['env_type' => 'Staging']), ($this->system)(['env_type' => null])];

    TelegramAlertRoute::create(['alert_type' => $type, 'is_off' => true]);
    $production = TelegramAlertRoute::create(['alert_type' => $type, 'environment' => 'Production', 'telegram_config_id' => ($this->channel)('Live')->id]);

    // A channel for one environment is sent to although the type is off elsewhere.
    expect($policy->telegramFor($live, $type))->toBeTrue()
        ->and($resolver->nameFor($live, $type))->toBe('Live')
        ->and($policy->telegramFor($unset, $type))->toBeTrue()
        ->and($resolver->nameFor($unset, $type))->toBe('Live')
        ->and($policy->telegramFor($staging, $type))->toBeFalse();

    // Emptied, it follows the type again.
    $production->update(['telegram_config_id' => null]);
    expect($policy->telegramFor($live, $type))->toBeFalse();
});

it('can be off in one environment only', function () {
    $type = TelegramAlertType::Resources;
    TelegramAlertRoute::create(['alert_type' => $type, 'telegram_config_id' => ($this->channel)('Infra')->id]);
    TelegramAlertRoute::create(['alert_type' => $type, 'environment' => 'Production', 'is_off' => true]);
    EnvironmentAlertPolicy::where('environment', 'Staging')->update(['telegram' => true]);
    AlertPolicy::clearCache();
    $staging = ($this->system)(['env_type' => 'Staging']);

    expect(app(AlertPolicy::class)->telegramFor(($this->system)(), $type))->toBeFalse()
        ->and(app(AlertPolicy::class)->telegramFor($staging, $type))->toBeTrue()
        ->and(app(AlertChannelResolver::class)->nameFor($staging, $type))->toBe('Infra');
});
