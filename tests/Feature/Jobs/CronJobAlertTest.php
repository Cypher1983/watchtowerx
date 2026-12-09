<?php

declare(strict_types=1);

use App\Jobs\SendCronJobAlertJob;
use App\Mail\CronJobAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    Mail::fake();

    $this->messages = [];
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')
        ->andReturnUsing(function ($config, $message) {
            $this->messages[] = $message;

            return ['success' => true];
        }));
    $this->partialMock(AlertContactService::class, fn ($mock) => $mock
        ->shouldReceive('getRecipientsForSystem')->andReturn(collect(['ops@example.com'])));

    $this->server = MonitoredSystem::factory()->create([
        'name' => 'Payroll Server', 'is_active' => true, 'beacon_alerts_enabled' => true,
    ]);

    // Report the jobs and run the alert job, as a beacon would
    $this->report = function (array ...$jobs): void {
        $ids = [];

        foreach ($jobs as $job) {
            $ids[] = $this->server->cronJobs()->updateOrCreate(['name' => $job['name']], array_merge([
                'status' => 'success', 'started_at' => '2026-12-09 02:00:00', 'last_reported_at' => now(),
            ], $job))->id;
        }

        dispatch_sync(new SendCronJobAlertJob($this->server, $ids));
    };
});

it('sends one combined alert for every job that needs attention', function () {
    ($this->report)(
        ['name' => 'backup', 'status' => 'failed', 'exit_code' => 2],
        ['name' => 'reports', 'overdue' => true, 'schedule' => '*/15 * * * *'],
        ['name' => 'sync'],
    );

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toContain('Cron Job Alert')
        ->toContain('backup: failed \\(exit code 2\\)')
        ->toContain('reports: missed its schedule \\(\\*/15 \\* \\* \\* \\*\\)')
        ->not->toContain('sync')
        ->and(Alert::sole()->only(['alert_type', 'message']))->toBe([
            'alert_type' => 'Warning',
            'message' => 'Cron jobs: backup failed (exit code 2); reports missed its schedule (*/15 * * * *)',
        ]);

    Mail::assertSent(CronJobAlert::class, fn (CronJobAlert $mail) => $mail->hasTo('ops@example.com')
        && count($mail->problems) === 2 && $mail->recovered === []);
});

it('does not repeat an alert for the same failed run', function () {
    ($this->report)(['name' => 'backup', 'status' => 'failed']);
    ($this->report)(['name' => 'backup', 'status' => 'failed']);

    expect($this->messages)->toHaveCount(1);
});

it('announces a recovery', function () {
    ($this->report)(['name' => 'backup', 'status' => 'failed']);
    ($this->report)(['name' => 'backup', 'started_at' => '2026-12-10 02:00:00']);

    expect($this->messages)->toHaveCount(2)
        ->and($this->messages[1])->toContain('Cron Jobs Recovered')->toContain('• backup')
        ->and(Alert::latest('id')->first()->alert_type)->toBe('Info');
});

it('sends nothing when nothing changed', function () {
    ($this->report)(['name' => 'backup']);

    expect($this->messages)->toBe([])
        ->and(Alert::count())->toBe(0);

    Mail::assertNothingSent();
});

it('respects the system and global alert switches', function (array|Closure $system, array $flags) {
    // A closure, so times are taken once the app (and its timezone) is up
    $this->server->update(value($system));

    foreach ($flags as $flag => $value) {
        ConfigService::set($flag, $value);
    }

    ($this->report)(['name' => 'backup', 'status' => 'failed']);

    expect($this->messages)->toBe([])
        ->and(Alert::count())->toBe(0);

    Mail::assertNothingSent();
})->with([
    'beacon alerts off' => [['beacon_alerts_enabled' => false], []],
    'system inactive' => [['is_active' => false], []],
    'in a silenced maintenance window' => [fn () => [
        'maintenance_starts_at' => now()->subHour(),
        'maintenance_ends_at' => now()->addHour(),
        'maintenance_suppress_alerts' => true,
    ], []],
    'telegram and email off' => [[], ['send_monitored_site_notifications' => false, 'send_monitored_site_email' => false]],
]);

it('sends only the channels that are on', function () {
    ConfigService::set('send_monitored_site_email', false);

    ($this->report)(['name' => 'backup', 'status' => 'failed']);

    expect($this->messages)->toHaveCount(1);
    Mail::assertNothingSent();
});
