<?php

declare(strict_types=1);

use App\Jobs\ResendTelegramMessageJob;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('telegram_disabled', false);
    TelegramConfig::create(['name' => 'ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    $this->failed = TelegramActivity::create([
        'message_text' => '*Shop* is DOWN', 'channel' => 'ops', 'kind' => 'message', 'status' => 'failed',
        'error' => 'Bad Gateway', 'parse_mode' => 'MarkdownV2', 'disable_link_preview' => true, 'sent_at' => now()->subMinutes(5),
    ]);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('sends a failed message again to the same channel, logged as its resend', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]])]);

    $this->actingAs($this->admin)->post(route('telegram-activity.resend', $this->failed))
        ->assertRedirect()->assertSessionHas('success');

    Http::assertSent(fn ($request) => $request['text'] === '*Shop* is DOWN'
        && $request['parse_mode'] === 'MarkdownV2'
        && $request['link_preview_options'] === ['is_disabled' => true]);
    expect($this->failed->resends()->sole())
        ->status->toBe(TelegramActivity::STATUS_SENT)
        ->channel->toBe('ops')
        ->telegram_message_id->toBe(99)
        ->and($this->failed->fresh()->canBeResent())->toBeFalse();
});

it('refuses a message that was delivered, a screenshot, or one with no channel', function () {
    Queue::fake();
    $sent = TelegramActivity::create(['message_text' => 'ok', 'channel' => 'ops', 'status' => 'sent', 'sent_at' => now()]);
    $photo = TelegramActivity::create(['message_text' => 'Screenshot', 'channel' => 'ops', 'kind' => 'photo', 'status' => 'failed', 'sent_at' => now()]);
    $nowhere = TelegramActivity::create(['message_text' => 'x', 'channel' => null, 'status' => 'failed', 'sent_at' => now()]);

    foreach ([$sent, $photo, $nowhere] as $activity) {
        $this->actingAs($this->admin)->post(route('telegram-activity.resend', $activity))->assertSessionHas('error');
    }

    Queue::assertNothingPushed();
});

it('sends a message only once however often Resend is pressed', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

    (new ResendTelegramMessageJob($this->failed))->handle(app(TelegramService::class));
    (new ResendTelegramMessageJob($this->failed))->handle(app(TelegramService::class));

    Http::assertSentCount(1);
});

it('is for those who may change the Telegram settings', function () {
    Queue::fake();
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->post(route('telegram-activity.resend', $this->failed))->assertRedirect(route('login'));
    $this->actingAs($viewer)->post(route('telegram-activity.resend', $this->failed))->assertForbidden();

    Queue::assertNothingPushed();
});

it('lists the messages not sent, with Resend offered until one gets through', function () {
    TelegramActivity::create(['message_text' => 'ok', 'channel' => 'ops', 'status' => 'sent', 'sent_at' => now()]);
    TelegramActivity::create(['message_text' => 'paused', 'channel' => 'ops', 'status' => 'held', 'sent_at' => now()]);

    $this->actingAs($this->admin)->get(route('telegram-activity', ['status' => 'failed']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', 'failed')
            ->where('statusCounts', ['failed' => 1, 'held' => 1])
            ->where('canResend', true)
            ->has('telegram.data', 1)
            ->where('telegram.data.0.id', $this->failed->id)
            ->where('telegram.data.0.can_resend', true));

    TelegramActivity::create(['message_text' => '*Shop* is DOWN', 'channel' => 'ops', 'status' => 'sent', 'resend_of_id' => $this->failed->id, 'sent_at' => now()]);

    $this->actingAs($this->admin)->get(route('telegram-activity', ['status' => 'failed']))
        ->assertInertia(fn (Assert $page) => $page->where('telegram.data.0.can_resend', false));
});

it('ignores an unknown status filter', function () {
    $this->actingAs($this->admin)->get(route('telegram-activity', ['status' => 'bogus']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', null)->has('telegram.data', 1));
});
