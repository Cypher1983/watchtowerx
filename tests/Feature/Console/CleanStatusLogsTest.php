<?php

declare(strict_types=1);

use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    MonitoredSystemStatusLog::factory()->create(['checked_at' => now()->subDays(120)]);
});

it('refuses to delete without --force', function () {
    $this->artisan('logs:clean-status')->assertFailed();

    expect(MonitoredSystemStatusLog::count())->toBe(1);
});

it('refuses to delete in production even with --force', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('logs:clean-status', ['--force' => true])->assertFailed();

    expect(MonitoredSystemStatusLog::count())->toBe(1);
});

it('allows a dry run in production without deleting anything', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('logs:clean-status', ['--dry-run' => true])->assertSuccessful();

    expect(MonitoredSystemStatusLog::count())->toBe(1);
});
