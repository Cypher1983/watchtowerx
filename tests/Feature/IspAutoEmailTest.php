<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Models\EnvironmentAlertPolicy;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\Server;
use App\Models\User;
use App\Services\Isp\IspAutoEmailService;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    EnvironmentAlertPolicy::updateOrCreate(['environment' => 'Production'], ['telegram' => true, 'email' => true, 'sound' => true, 'isp_email' => true]);
    AlertPolicy::clearCache();
    $this->isp = Isp::factory()->create([
        'name' => 'Fibre Co', 'support_email' => 'support@fibre.co',
        'outage_email_policy' => Isp::EMAIL_POLICY_AUTO, 'outage_email_after_minutes' => 10,
    ]);
    $this->server = Server::factory()->create(['name' => 'web-01']);
});

function autoSite(array $overrides = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'isp_id' => test()->isp->id, 'server_id' => test()->server->id, 'env_type' => 'Production',
        'is_active' => true, 'is_online' => false, 'http_online' => false, 'beacon_online' => false,
        'last_downtime_at' => now()->subMinutes(12)->startOfSecond(),
        ...$overrides,
    ]);
}

it('emails the ISP once about its sites on one server that are down past its wait', function () {
    $portal = autoSite(['name' => 'Portal']);
    $shop = autoSite(['name' => 'Shop']);
    $service = app(IspAutoEmailService::class);

    expect($service->sendDue())->toBe(1)
        ->and($service->sendDue())->toBe(0);

    $email = IspNotification::sole();
    expect($email->channel)->toBe(IspNotification::CHANNEL_APP)
        ->and($email->sent_by_user_id)->toBeNull()
        ->and($email->server_id)->toBe($this->server->id)
        ->and($email->sites()->pluck('monitored_systems.id')->sort()->values()->all())->toBe([$portal->id, $shop->id]);
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
});

it('waits for the ISP wait, or the default when it sets none', function () {
    autoSite(['last_downtime_at' => now()->subMinutes(5)]);
    expect(app(IspAutoEmailService::class)->sendDue())->toBe(0);

    $this->isp->update(['outage_email_after_minutes' => null]);
    $site = autoSite(['last_downtime_at' => now()->subMinutes(Isp::DEFAULT_EMAIL_AFTER_MINUTES - 1)]);
    expect(app(IspAutoEmailService::class)->isDue($site->fresh('isp')))->toBeFalse();

    $site->update(['last_downtime_at' => now()->subMinutes(Isp::DEFAULT_EMAIL_AFTER_MINUTES)]);
    expect(app(IspAutoEmailService::class)->isDue($site->fresh('isp')))->toBeTrue();
});

it('emails nobody unless every condition holds', function (Closure $change) {
    $site = autoSite();
    $change($site);
    AlertPolicy::clearCache();

    expect(app(IspAutoEmailService::class)->sendDue())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'sending switched off' => [fn () => ConfigService::set('isp_email_sending', false)],
    'manual ISP' => [fn () => test()->isp->update(['outage_email_policy' => Isp::EMAIL_POLICY_MANUAL])],
    'environment not allowed' => [fn () => EnvironmentAlertPolicy::where('environment', 'Production')->update(['isp_email' => false])],
    'agent still reports' => [fn (MonitoredSystem $site) => $site->update(['beacon_online' => true])],
    'no agent' => [fn (MonitoredSystem $site) => $site->update(['beacon_online' => null])],
    'maintenance suppresses alerts' => [fn (MonitoredSystem $site) => $site->update([
        'maintenance_starts_at' => now()->subMinute(), 'maintenance_ends_at' => now()->addHour(), 'maintenance_suppress_alerts' => true,
    ])],
    'already emailed by hand' => [function (MonitoredSystem $site): void {
        app(IspOutageEmailService::class)->queueSend($site->fresh('isp'), null);
        Queue::fake();
    }],
    'site up' => [fn (MonitoredSystem $site) => $site->update(['is_online' => true, 'http_online' => true, 'beacon_online' => true])],
]);

it('is scheduled every minute and allowed to run', function () {
    expect(ScheduledTask::where('command', 'isp-emails:send-due')->value('cron_expression'))->toBe('* * * * *')
        ->and(ScheduledTask::ALLOWED_COMMANDS)->toContain('isp-emails:send-due');

    $this->artisan('isp-emails:send-due')->expectsOutputToContain('ISP outage emails queued')->assertSuccessful();
});

it('saves an ISP policy and wait, manual to start', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $isp = Isp::factory()->create(['code' => 'NEW']);
    expect($isp->fresh()->outage_email_policy)->toBe(Isp::EMAIL_POLICY_MANUAL);

    $this->actingAs($admin)->put(route('isps.update', $isp), [
        'name' => $isp->name, 'code' => 'NEW', 'is_active' => true,
        'outage_email_policy' => 'auto', 'outage_email_after_minutes' => 20,
    ])->assertSessionHasNoErrors();

    expect($isp->fresh()->only(['outage_email_policy', 'outage_email_after_minutes']))->toBe(['outage_email_policy' => 'auto', 'outage_email_after_minutes' => 20]);

    $this->actingAs($admin)->put(route('isps.update', $isp), [
        'name' => $isp->name, 'code' => 'NEW', 'is_active' => true, 'outage_email_policy' => 'always',
    ])->assertSessionHasErrors('outage_email_policy');
});

it('switches ISP emails for an environment in Settings', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->patch(route('settings.update-environment-alert-policy', 'Staging'), [
        'telegram' => false, 'email' => true, 'sound' => false, 'isp_email' => true,
    ])->assertSessionHasNoErrors();

    expect(app(AlertPolicy::class)->ispEmail(MonitoredSystem::factory()->create(['env_type' => 'Staging'])))->toBeTrue()
        ->and(app(AlertPolicy::class)->ispEmail(MonitoredSystem::factory()->create(['env_type' => 'Development'])))->toBeFalse();
});
