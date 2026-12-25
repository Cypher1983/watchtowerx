<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Jobs\RecordQueueHeartbeatJob;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\SelfHealthService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-13 10:00:00');
    Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);
    $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    ConfigService::set('monitoring_telegram_config_id', $channel->id);
});

function health(): SelfHealthService
{
    return app(SelfHealthService::class);
}

/** @return list<string> */
function telegramTexts(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_contains($request->url(), 'api.telegram.org'))
        ->map(fn (ClientRequest $request) => $request['text'])
        ->values()->all();
}

it('runs the beat every minute from the scheduler', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'self-health:beat'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('* * * * *');
});

it('records the scheduler and queues the queue heartbeat', function () {
    Queue::fake();

    $this->artisan('self-health:beat')->assertSuccessful();

    Queue::assertPushed(RecordQueueHeartbeatJob::class);
    expect(health()->report()['scheduler']['ok'])->toBeTrue()
        ->and(health()->report()['queue']['last_at'])->toBeNull();
});

it('reports healthy while both beat, and stale after five minutes', function () {
    $this->artisan('self-health:beat'); // the sync queue runs the heartbeat job at once

    expect(health()->report())->ok->toBeTrue();

    $this->travel(SelfHealthService::STALE_MINUTES + 1)->minutes();

    expect(health()->report())
        ->ok->toBeFalse()
        ->scheduler->ok->toBeFalse()
        ->queue->ok->toBeFalse();
});

it('answers the uptime monitor with 200 or 503 and no counts', function () {
    $this->getJson(route('health.self'))->assertStatus(503)->assertExactJson(['status' => 'stale', 'scheduler' => 'stale', 'queue' => 'stale']);

    $this->artisan('self-health:beat');

    $this->getJson(route('health.self'))->assertOk()->assertExactJson(['status' => 'ok', 'scheduler' => 'ok', 'queue' => 'ok']);
});

it('pings the outside dead-man check from the queue, https only', function () {
    config(['services.heartbeat.ping_url' => 'https://hc-ping.example.com/abc']);
    RecordQueueHeartbeatJob::dispatchSync();
    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://hc-ping.example.com/abc');

    Http::fake();
    config(['services.heartbeat.ping_url' => 'http://hc-ping.example.com/abc']);
    RecordQueueHeartbeatJob::dispatchSync();
    Http::assertNothingSent();
});

it('alerts once when the queue stops and once when it runs again', function () {
    health()->recordQueue();
    Queue::fake(); // the worker is down: heartbeat jobs pile up unrun

    $this->travel(SelfHealthService::STALE_MINUTES + 1)->minutes();
    $this->artisan('self-health:beat');
    $this->travel(1)->minutes();
    $this->artisan('self-health:beat');

    expect(telegramTexts())->toHaveCount(1)
        ->and(telegramTexts()[0])->toContain('the queue has stopped');

    health()->recordQueue(); // the worker is back
    $this->artisan('self-health:beat');
    $this->artisan('self-health:beat');

    expect(telegramTexts())->toHaveCount(2)
        ->and(telegramTexts()[1])->toContain('the queue is running again');
});

it('does not alert about a queue that never ran', function () {
    Queue::fake();

    $this->artisan('self-health:beat');

    expect(telegramTexts())->toBe([]);
});

it('shows the System health card to admins', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $this->artisan('self-health:beat');

    $this->actingAs($admin)->get(route('settings.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selfHealth.ok', true)
            ->where('selfHealth.ping_configured', false)
            ->has('selfHealth.pending_jobs')
            ->has('selfHealth.failed_jobs'));
});

it('alerts the channel chosen for its own health, and none while that is off', function () {
    $route = TelegramAlertRoute::create(['alert_type' => TelegramAlertType::SelfHealth, 'telegram_config_id' => TelegramConfig::create(['name' => 'Own', 'bot_token' => '123:own', 'chat_id' => '-200', 'is_active' => true])->id]);
    health()->recordQueue();
    Queue::fake();

    $this->travel(SelfHealthService::STALE_MINUTES + 1)->minutes();
    $this->artisan('self-health:beat');

    Http::assertSent(fn (ClientRequest $request) => $request['chat_id'] === '-200');
    expect(telegramTexts())->toHaveCount(1);

    $route->update(['telegram_config_id' => null, 'is_off' => true]);
    health()->recordQueue();
    $this->artisan('self-health:beat');

    expect(telegramTexts())->toHaveCount(1);
});
