<?php

declare(strict_types=1);

use App\Models\MaintenanceSchedule;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\User;
use App\Services\MonitoredSystemServices\MaintenanceScheduleService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// The tests run in Africa/Johannesburg (phpunit.xml); 13 Dec 2026 is a Sunday.
beforeEach(function () {
    $this->travelTo('2026-12-13 02:30:00');
    $this->seed(RolePermissionSeeder::class);
    $this->site = MonitoredSystem::factory()->create(['name' => 'Portal', 'is_active' => true]);
    $this->manager = tap(User::factory()->create())->assignRole('manager');
});

function weekly(MonitoredSystem $site, array $days, string $startsAt, int $minutes, array $extra = []): MaintenanceSchedule
{
    return $site->maintenanceSchedules()->create([
        'days' => $days, 'starts_at' => $startsAt, 'duration_minutes' => $minutes, ...$extra,
    ]);
}

it('knows when a window covers now', function (array $days, string $startsAt, int $minutes, ?string $end) {
    $schedule = weekly($this->site, $days, $startsAt, $minutes);

    expect(app(MaintenanceScheduleService::class)->currentEnd($schedule)?->format('Y-m-d H:i'))->toBe($end);
})->with([
    'inside, Sunday 02:00 for an hour' => [[0], '02:00:00', 60, '2026-12-13 03:00'],
    'before it opens' => [[0], '03:00:00', 60, null],
    'after it closed' => [[0], '01:00:00', 60, null],
    'another weekday' => [[1, 2], '02:00:00', 60, null],
    'opened Saturday night, still open' => [[6], '23:00:00', 240, '2026-12-13 03:00'],
    'opened Saturday night, closed already' => [[6], '23:00:00', 120, null],
]);

it('opens the site\'s window until the scheduled end, muting alerts', function () {
    weekly($this->site, [0], '02:00:00', 60, ['suppress_status_flips' => true]);

    $this->artisan('maintenance:apply')->expectsOutputToContain('1 maintenance windows opened')->assertSuccessful();

    $site = $this->site->fresh();
    expect($site->isInMaintenance())->toBeTrue()
        ->and($site->maintenance_suppress_alerts)->toBeTrue()
        ->and($site->maintenance_suppress_status_flips)->toBeTrue()
        ->and($site->maintenance_ends_at->format('H:i'))->toBe('03:00');

    // The next run finds it open already.
    $this->artisan('maintenance:apply')->expectsOutputToContain('0 maintenance windows opened');
});

it('extends a shorter window already open, and never shortens a longer one', function () {
    weekly($this->site, [0], '02:00:00', 60);
    $this->site->update(['maintenance_starts_at' => now()->subMinutes(5), 'maintenance_ends_at' => now()->addMinutes(5), 'maintenance_suppress_alerts' => true]);

    $this->artisan('maintenance:apply');
    expect($this->site->fresh()->maintenance_ends_at->format('H:i'))->toBe('03:00');

    $this->site->update(['maintenance_ends_at' => now()->addHours(3)]);
    $this->artisan('maintenance:apply');
    expect($this->site->fresh()->maintenance_ends_at->format('H:i'))->toBe('05:30');
});

it('keeps a one-off window someone set for later', function () {
    weekly($this->site, [0], '02:00:00', 60);
    $this->site->update(['maintenance_starts_at' => now()->addDay(), 'maintenance_ends_at' => now()->addDay()->addHour()]);

    $this->artisan('maintenance:apply');

    expect($this->site->fresh()->maintenance_starts_at->toDateString())->toBe('2026-12-14');
});

it('ignores paused schedules and paused sites', function () {
    weekly($this->site, [0], '02:00:00', 60, ['is_active' => false]);
    $paused = MonitoredSystem::factory()->create(['is_active' => false]);
    weekly($paused, [0], '02:00:00', 60);

    $this->artisan('maintenance:apply')->expectsOutputToContain('0 maintenance windows opened');
});

it('is an allowed scheduled command that runs every minute', function () {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain('maintenance:apply')
        ->and(ScheduledTask::where('command', 'maintenance:apply')->value('cron_expression'))->toBe('* * * * *');
});
