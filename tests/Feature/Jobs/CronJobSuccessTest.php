<?php

declare(strict_types=1);

use App\Jobs\SendCronJobSuccessJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00', config('app.timezone')));
    ConfigService::set('send_monitored_site_notifications', true);

    $this->messages = [];
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')
        ->andReturnUsing(function (...$args) {
            $this->messages[] = ['text' => $args[1], 'silent' => $args[7] ?? null];

            return ['success' => true];
        }));

    $this->system = MonitoredSystem::factory()->create([
        'name' => 'Payroll', 'is_active' => true, 'beacon_alerts_enabled' => true,
    ]);

    // Report a job and run the success job, as a beacon would
    $this->report = function (array $job): void {
        $id = $this->system->cronJobs()->updateOrCreate(['name' => $job['name'] ?? 'backup:run'], array_merge([
            'status' => 'success',
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(2),
            'duration_ms' => 180_000,
            'notify_on_success' => true,
            'last_reported_at' => now(),
        ], $job))->id;

        dispatch_sync(new SendCronJobSuccessJob($this->system, [$id]));
    };
});

it('announces a success quietly once', function () {
    ($this->report)([]);
    ($this->report)([]);

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0]['silent'])->toBeTrue()
        ->and($this->messages[0]['text'])->toContain('Payroll: cron job succeeded')
        ->toContain('backup:run · took 3 min')
        ->and(Alert::count())->toBe(0);
});

it('announces the next run again', function () {
    ($this->report)([]);
    ($this->report)(['started_at' => now()->subMinute(), 'finished_at' => now()]);

    expect($this->messages)->toHaveCount(2);
});

it('uses the friendly name', function () {
    ($this->report)(['display_name' => 'Nightly backup']);

    expect($this->messages[0]['text'])->toContain('Nightly backup')->not->toContain('backup:run');
});

it('leaves out jobs without the setting, muted jobs and failed runs', function () {
    ($this->report)(['notify_on_success' => false]);
    ($this->report)(['name' => 'muted', 'muted' => true]);
    ($this->report)(['name' => 'failing', 'status' => 'failed', 'exit_code' => 1]);

    expect($this->messages)->toBe([]);
});

it('does not announce an old success when the setting is turned on', function () {
    ($this->report)(['started_at' => now()->subHours(10), 'finished_at' => now()->subHours(9)]);

    expect($this->messages)->toBe([]);
});

it('claims the success while Telegram is off, so it is not replayed', function () {
    ConfigService::set('send_monitored_site_notifications', false);
    ($this->report)([]);

    ConfigService::set('send_monitored_site_notifications', true);
    ($this->report)([]);

    expect($this->messages)->toBe([]);
});
