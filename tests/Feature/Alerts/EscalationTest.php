<?php

declare(strict_types=1);

use App\Mail\SiteEscalationAlert;
use App\Models\Alert;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-13 14:30:00');
    $this->seed(RolePermissionSeeder::class);
    AlertPolicy::clearCache();
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 900]])]);

    $this->bot = TelegramConfig::create([
        'name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100',
        'is_active' => true, 'webhook_connected_at' => now(),
    ]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Customer portal', 'url' => 'https://portal.example.com', 'env_type' => 'Production',
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 14:10:00',
    ]);
    $this->ann = tap(User::factory()->create(['name' => 'Ann Smith', 'email' => 'ann@example.com', 'telegram_user_id' => 777, 'on_call' => true]))->assignRole('manager');
    escalateAfter(15);
});

function escalateAfter(?int $minutes, string $environment = 'Production'): void
{
    EnvironmentAlertPolicy::where('environment', $environment)->update(['escalate_after_minutes' => $minutes]);
    AlertPolicy::clearCache();
}

/** @return list<ClientRequest> */
function escalationMessages(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'))
        ->values()->all();
}

it('pages the people on call once an outage stays unacknowledged past the limit', function () {
    $this->artisan('alerts:escalate')->expectsOutputToContain('1 outages escalated')->assertSuccessful();

    $messages = escalationMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['chat_id'])->toBe('777')
        ->and($messages[0]['text'])->toContain('Outage not acknowledged')->toContain('Customer portal')
        ->and($messages[0]['disable_notification'] ?? false)->toBeFalse()
        ->and(json_encode($messages[0]['reply_markup']))->toContain('ack:'.$this->site->id);
    Mail::assertSent(SiteEscalationAlert::class, fn ($mail) => $mail->hasTo('ann@example.com') && $mail->minutes === 15);
    expect(Alert::where('system_id', $this->site->id)->sole())
        ->alert_type->toBe('Critical')
        ->message->toContain('paged Ann Smith');
    expect($this->site->fresh()->escalated_at)->not->toBeNull();
});

it('pages once per outage, and again for the next one', function () {
    $this->artisan('alerts:escalate');
    $this->travel(5)->minutes();
    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toHaveCount(1);

    // Back up, then down again: a new outage.
    $this->site->update(['last_downtime_at' => now()]);
    $this->travel(16)->minutes();
    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toHaveCount(2);
});

it('waits for the limit', function () {
    escalateAfter(30);

    $this->artisan('alerts:escalate')->expectsOutputToContain('0 outages escalated');

    expect(escalationMessages())->toBe([])->and($this->site->fresh()->escalated_at)->toBeNull();
});

it('never escalates when the environment has no limit', function () {
    escalateAfter(null);

    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toBe([]);
    Mail::assertNothingSent();
});

it('leaves an acknowledged outage alone', function () {
    $this->site->acknowledgeOutage($this->ann);

    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toBe([]);
});

it('stays quiet in a maintenance window that suppresses alerts', function () {
    $this->site->update(['maintenance_starts_at' => now()->subHour(), 'maintenance_ends_at' => now()->addHour(), 'maintenance_suppress_alerts' => true]);

    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toBe([]);
});

it('pages only active people on call who may see the site', function () {
    User::factory()->create(['name' => 'Off duty', 'telegram_user_id' => 801, 'on_call' => false])->assignRole('manager');
    User::factory()->create(['name' => 'Gone', 'telegram_user_id' => 802, 'on_call' => true, 'is_active' => false])->assignRole('manager');
    User::factory()->create(['name' => 'No access', 'telegram_user_id' => 803, 'on_call' => true]);

    $this->artisan('alerts:escalate');

    expect(collect(escalationMessages())->pluck('chat_id')->all())->toBe(['777']);
    Mail::assertSentCount(1);
});

it('emails someone on call who has not linked Telegram', function () {
    $this->ann->update(['telegram_user_id' => null]);

    $this->artisan('alerts:escalate');

    expect(escalationMessages())->toBe([]);
    Mail::assertSent(SiteEscalationAlert::class, fn ($mail) => $mail->hasTo('ann@example.com'));
});

it('records that nobody is on call', function () {
    $this->ann->update(['on_call' => false]);

    $this->artisan('alerts:escalate');

    expect(Alert::where('system_id', $this->site->id)->sole())
        ->alert_type->toBe('Warning')
        ->message->toContain('nobody is on call');
});

it('lets people put themselves on call from their profile', function () {
    $this->actingAs($this->ann)
        ->patch(route('profile.on-call.update'), ['on_call' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($this->ann->fresh()->on_call)->toBeFalse();

    $this->actingAs($this->ann)->patch(route('profile.on-call.update'), [])->assertSessionHasErrors('on_call');
});

it('saves an environment escalation time within limits', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $switches = ['telegram' => true, 'email' => true, 'sound' => false];

    $this->actingAs($admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), [...$switches, 'escalate_after_minutes' => 20])
        ->assertSessionHasNoErrors();
    expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->escalate_after_minutes)->toBe(20);

    $this->actingAs($admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), [...$switches, 'escalate_after_minutes' => 0])
        ->assertSessionHasErrors('escalate_after_minutes');
    $this->actingAs($admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), [...$switches, 'escalate_after_minutes' => 1441])
        ->assertSessionHasErrors('escalate_after_minutes');

    $this->actingAs($admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), [...$switches, 'escalate_after_minutes' => null])
        ->assertSessionHasNoErrors();
    expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->escalate_after_minutes)->toBeNull();
});

it('shows who is on call in Settings', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('settings.index'))
        ->assertInertia(fn ($page) => $page->where('onCallUsers', ['Ann Smith']));
});

it('is an allowed scheduled command that runs every minute', function () {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain('alerts:escalate')
        ->and(ScheduledTask::where('command', 'alerts:escalate')->value('cron_expression'))->toBe('* * * * *');
});
