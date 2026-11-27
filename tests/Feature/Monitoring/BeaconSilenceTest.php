<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\User;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

const SILENCE_THRESHOLD_MINUTES = 5;

beforeEach(function () {
    Queue::fake();

    $this->server = MonitoredSystem::factory()->create([
        'is_active' => true,
        'is_online' => true,
        'status' => 'Up',
        'consecutive_failures' => 0,
        'enable_beaconx_monitoring' => true,
        'enable_cron_monitoring' => false,
        'http_checks_enabled' => false,
        'beacon_alerts_enabled' => true,
        'beacon_silence_threshold_minutes' => SILENCE_THRESHOLD_MINUTES,
        'last_beacon_at' => now(),
    ]);
});

/** Advance past the silence threshold, then run one heartbeat check cycle. */
function runSilentCycle(int $minutesLater = 2): void
{
    test()->travel($minutesLater)->minutes();
    test()->artisan('app:check-heartbeats')->assertSuccessful();
}

/** Read a private constructor-promoted property of a queued job. */
function jobProperty(object $job, string $property): mixed
{
    return (fn () => $this->{$property})->call($job);
}

function openSilence(MonitoredSystem $server): ?MonitoredSystemBeaconError
{
    return MonitoredSystemBeaconError::where('monitored_system_id', $server->id)
        ->where('type', 'silence')
        ->whereNull('resolved_at')
        ->first();
}

it('keeps one open silence per outage and counts each missed check on it', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();
    runSilentCycle();

    expect(MonitoredSystemBeaconError::where('type', 'silence')->count())->toBe(1)
        ->and(openSilence($this->server)->consecutive_failures)->toBe(3);
});

it('does not flip down or alert on a single late check', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);

    $server = $this->server->fresh();

    expect($server->is_online)->toBeTrue()
        ->and($server->status)->toBe('Up')
        ->and(openSilence($server)->consecutive_failures)->toBe(1);
    Queue::assertNothingPushed();
});

it('marks the system down and alerts exactly once when the silence is confirmed', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    $server = $this->server->fresh();

    expect($server->is_online)->toBeFalse()
        ->and($server->status)->toBe('Down')
        ->and($server->beacon_online)->toBeFalse()
        ->and(openSilence($server)->last_alert_sent_at)->not->toBeNull();
    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);
    Queue::assertPushed(SendBeaconSilentAlertJob::class, fn ($job) => jobProperty($job, 'isReminder') === false
        && jobProperty($job, 'missedChecks') === MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES);
});

it('does not repeat the alert on later cycles and reminds after the reminder interval', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();
    runSilentCycle();
    runSilentCycle();

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);

    runSilentCycle(31);

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 2);
    Queue::assertPushed(SendBeaconSilentAlertJob::class, fn ($job) => jobProperty($job, 'isReminder') === true);
});

it('skips the still-silent reminder once the outage is acknowledged', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();
    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);

    $this->server->fresh()->acknowledgeOutage(User::factory()->create());
    runSilentCycle(31);

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);
});

it('re-checks the row before acting, so a beacon that arrived meanwhile is not overwritten', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);

    // CheckHeartbeats loaded this copy, then the agent reported before the handler ran.
    $staleCandidate = $this->server->fresh();
    $this->server->fresh()->update(['last_beacon_at' => now()]);

    app(UrlMonitorService::class)->handleHeartbeatSilent($staleCandidate);
    app(UrlMonitorService::class)->handleHeartbeatSilent($staleCandidate);

    expect($this->server->fresh()->is_online)->toBeTrue()
        ->and(openSilence($this->server)->consecutive_failures)->toBe(1);
    Queue::assertNothingPushed();
});

it('honours the per-system threshold over the global one', function () {
    $this->server->update(['beacon_silence_threshold_minutes' => 30]);

    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    expect(openSilence($this->server))->toBeNull()
        ->and($this->server->fresh()->is_online)->toBeTrue();
});

it('treats an agent that has never reported as pending, not down', function () {
    $this->server->update(['last_beacon_at' => null]);

    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();
    runSilentCycle();

    $server = $this->server->fresh();

    expect($server->isBeaconPending())->toBeTrue()
        ->and($server->is_online)->toBeTrue()
        ->and(openSilence($server))->toBeNull();
    Queue::assertNothingPushed();
});

function sendBeacon(MonitoredSystem $server): void
{
    // Tokens are stored hashed; issue one to send in plaintext.
    $token = $server->generateApiToken();

    test()->postJson('/v1/report', ['system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30]], [
        'X-Beacon-Token' => $token,
    ])->assertOk();
}

it('sends one recovery alert when a confirmed silence ends', function () {
    $this->server->generateApiToken();
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    sendBeacon($this->server->fresh());

    $server = $this->server->fresh();
    expect($server->is_online)->toBeTrue()
        ->and(openSilence($server))->toBeNull();
    Queue::assertPushed(SendSiteUpAlertJob::class, 1);
});

it('sends no recovery alert when an unconfirmed late beacon arrives', function () {
    $this->server->generateApiToken();
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);

    sendBeacon($this->server->fresh());

    expect(openSilence($this->server))->toBeNull();
    Queue::assertNotPushed(SendSiteUpAlertJob::class);
    Queue::assertNotPushed(SendBeaconSilentAlertJob::class);
});

it('sends no recovery alert when beacon alerts are disabled', function () {
    $this->server->update(['beacon_alerts_enabled' => false]);
    $this->server->generateApiToken();
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    sendBeacon($this->server->fresh());

    Queue::assertNotPushed(SendSiteUpAlertJob::class);
});

it('alerts once for an already-long silence that was never alerted', function () {
    // e.g. a silence open since before confirmation counting existed, with no alert sent.
    MonitoredSystemBeaconError::factory()->silence(40)->create([
        'monitored_system_id' => $this->server->id,
        'occurred_at' => now()->subHours(3),
    ]);
    $this->server->update(['beacon_online' => false, 'is_online' => false, 'status' => 'Down']);

    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);
    Queue::assertPushed(SendBeaconSilentAlertJob::class, fn ($job) => jobProperty($job, 'isReminder') === false);
});

it('throttles beacon alerts on the silence, independently of HTTP alert timestamps', function () {
    // A recent HTTP down alert must not suppress the first beacon-silent alert.
    $this->server->update(['last_alert_sent_at' => now()]);

    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 1);
});
