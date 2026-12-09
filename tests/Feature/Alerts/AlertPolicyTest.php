<?php

declare(strict_types=1);

use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    AlertPolicy::clearCache();
    $this->policy = app(AlertPolicy::class);
});

it('alerts production on every channel and the other environments by email only, by default', function (string $environment, bool $telegram, bool $email, bool $sound) {
    $system = MonitoredSystem::factory()->create(['env_type' => $environment]);

    expect($this->policy->telegram($system))->toBe($telegram)
        ->and($this->policy->email($system))->toBe($email)
        ->and($this->policy->sound($environment))->toBe($sound);
})->with([
    ['Production', true, true, true],
    ['Staging', false, true, false],
    ['Development', false, true, false],
]);

it('follows the stored policy', function () {
    EnvironmentAlertPolicy::updateOrCreate(['environment' => 'Staging'], ['telegram' => true, 'email' => false, 'sound' => false]);
    AlertPolicy::clearCache();
    $system = MonitoredSystem::factory()->create(['env_type' => 'Staging']);

    expect($this->policy->telegram($system))->toBeTrue()
        ->and($this->policy->email($system))->toBeFalse();
});

it('never overrides the global switches', function () {
    ConfigService::set('send_monitored_site_notifications', false);
    ConfigService::set('send_monitored_site_email', false);
    $system = MonitoredSystem::factory()->create(['env_type' => 'Production']);

    expect($this->policy->telegram($system))->toBeFalse()
        ->and($this->policy->email($system))->toBeFalse();
});

it('sounds events that belong to no system', function () {
    expect($this->policy->sound(null))->toBeTrue()
        ->and($this->policy->silentEnvironments())->toBe(['Staging', 'Development']);
});

it('tags Telegram messages outside production', function () {
    $telegram = app(TelegramService::class);

    expect($this->policy->tagged(MonitoredSystem::factory()->create(['env_type' => 'Staging']), 'Down', $telegram))
        ->toBe("*\[Staging\]*\nDown")
        ->and($this->policy->tagged(MonitoredSystem::factory()->create(['env_type' => 'Production']), 'Down', $telegram))
        ->toBe('Down');
});
