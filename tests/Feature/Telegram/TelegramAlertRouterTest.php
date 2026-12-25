<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Models\AuditLog;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramAlertRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $channel = fn (string $name) => TelegramConfig::create(['name' => $name, 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
    $this->monitoring = $channel('Monitoring');
    $this->reports = $channel('Reports');
    ConfigService::set('monitoring_telegram_config_id', $this->monitoring->id);
    $this->router = app(TelegramAlertRouter::class);
});

function routeType(TelegramAlertType $type, ?int $channelId, bool $off = false): void
{
    app(TelegramAlertRouter::class)->save([['alert_type' => $type->value, 'environment' => 'all', 'telegram_config_id' => $channelId, 'is_off' => $off]]);
}

it('sends every type to the monitoring channel until a choice is made', function (TelegramAlertType $type) {
    expect($this->router->isOff($type))->toBeFalse()
        ->and($this->router->channelFor($type))->toBe('Monitoring');
})->with(TelegramAlertType::cases());

it('sends a type to its own channel and leaves the others alone', function () {
    routeType(TelegramAlertType::DailyDigest, $this->reports->id);

    expect($this->router->channelFor(TelegramAlertType::DailyDigest))->toBe('Reports')
        ->and($this->router->channelFor(TelegramAlertType::SecurityFindings))->toBe('Monitoring');
});

it('goes back to the monitoring channel when the chosen one is turned off or deleted', function () {
    routeType(TelegramAlertType::DailyDigest, $this->reports->id);

    $this->reports->update(['is_active' => false]);
    expect($this->router->channelFor(TelegramAlertType::DailyDigest))->toBe('Monitoring');

    $this->reports->delete();
    expect(TelegramAlertRoute::sole())->telegram_config_id->toBeNull()->is_off->toBeFalse()
        ->and($this->router->channelFor(TelegramAlertType::DailyDigest))->toBe('Monitoring');
});

it('has no channel for a type that is off, and drops the channel it had', function () {
    routeType(TelegramAlertType::DailyDigest, $this->reports->id);
    routeType(TelegramAlertType::DailyDigest, $this->reports->id, off: true);

    expect($this->router->isOff(TelegramAlertType::DailyDigest))->toBeTrue()
        ->and($this->router->channelFor(TelegramAlertType::DailyDigest))->toBeNull()
        ->and(TelegramAlertRoute::sole()->telegram_config_id)->toBeNull();
});

it('records who changed a route, from the first choice on', function () {
    $this->actingAs(User::factory()->create());

    routeType(TelegramAlertType::DailyDigest, $this->reports->id);

    expect(AuditLog::where('subject_type', 'TelegramAlertRoute')->sole())
        ->event->toBe('updated')
        ->subject_label->toBe('Daily digest')
        ->changes->toEqual(['telegram_config_id' => ['old' => null, 'new' => $this->reports->id]]);
});
