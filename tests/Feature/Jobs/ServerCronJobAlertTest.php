<?php

declare(strict_types=1);

use App\Jobs\SendServerCronJobAlertJob;
use App\Mail\CronJobAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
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

    $this->host = Server::factory()->create(['name' => 'web-01']);
    $this->makeApp = fn (string $name, array $attributes = []) => MonitoredSystem::factory()->create($attributes + [
        'name' => $name, 'is_active' => true, 'beacon_alerts_enabled' => true, 'server_id' => $this->host->id,
    ]);
    $this->job = fn (MonitoredSystem $system, array $attributes) => $system->cronJobs()->create($attributes + [
        'status' => 'success', 'started_at' => '2026-12-09 02:00:00', 'last_reported_at' => now(),
    ]);
});

it('sends one message for the server, with a job reported alike by several apps on one line', function () {
    $shop = ($this->makeApp)('Shop');
    $blog = ($this->makeApp)('Blog');
    ($this->job)($shop, ['name' => 'backup', 'status' => 'failed', 'exit_code' => 2]);
    ($this->job)($blog, ['name' => 'backup', 'status' => 'failed', 'exit_code' => 2]);
    ($this->job)($blog, ['name' => 'sitemap', 'status' => 'failed', 'exit_code' => 1]);

    dispatch_sync(new SendServerCronJobAlertJob($this->host->id));

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toContain('*Server*: web\-01')
        ->and($this->messages[0])->toContain('• backup: failed \(exit code 2\) \(Blog, Shop\)')
        ->and($this->messages[0])->toContain('• sitemap: failed \(exit code 1\) \(Blog\)')
        ->and(Alert::where('system_id', $shop->id)->value('message'))->toBe('Cron jobs: backup failed (exit code 2)')
        ->and(Alert::where('system_id', $blog->id)->value('message'))->toBe('Cron jobs: backup failed (exit code 2); sitemap failed (exit code 1)');
    Mail::assertSent(CronJobAlert::class, 2);
});

it('alerts each change once, however many times it runs', function () {
    ($this->job)(($this->makeApp)('Shop'), ['name' => 'backup', 'status' => 'failed', 'exit_code' => 2]);

    dispatch_sync(new SendServerCronJobAlertJob($this->host->id));
    dispatch_sync(new SendServerCronJobAlertJob($this->host->id));

    expect($this->messages)->toHaveCount(1);
});

it('leaves out apps whose beacon alerts are off, but still claims their changes', function () {
    $quiet = ($this->makeApp)('Quiet', ['beacon_alerts_enabled' => false]);
    $job = ($this->job)($quiet, ['name' => 'backup', 'status' => 'failed']);

    dispatch_sync(new SendServerCronJobAlertJob($this->host->id));

    expect($this->messages)->toBe([])
        ->and(Alert::count())->toBe(0)
        ->and($job->fresh()->alerted_problem)->toBe('failed');
});

it('is unique per server until it runs', function () {
    expect((new SendServerCronJobAlertJob($this->host->id))->uniqueId())->toBe((string) $this->host->id);
});
