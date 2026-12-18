<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemCronJobEvent;
use App\Models\User;
use App\Services\MonitoredSystemServices\CronJobAlertService;
use App\Services\MonitoredSystemServices\CronJobSyncService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->site = MonitoredSystem::factory()->create(['name' => 'Portal', 'is_active' => true]);
    $this->manager = tap(User::factory()->create())->assignRole('manager');
    $this->job = $this->site->cronJobs()->create([
        'name' => 'backup', 'status' => 'success', 'started_at' => '2026-12-18 02:00:00', 'last_reported_at' => now(),
    ]);
    $this->settings = fn (array $overrides = []) => array_merge([
        'display_name' => 'Nightly backup',
        'owner' => 'Ops team',
        'criticality' => 'critical',
        'notify_on_success' => true,
        'must_succeed_within_hours' => 26,
        'max_run_minutes' => 90,
        'muted' => false,
    ], $overrides);
    AuditLog::query()->delete();
});

it('saves a job\'s settings and records who changed them', function () {
    $this->actingAs($this->manager)
        ->patch(route('monitored-sites.cron-jobs.update', [$this->site, $this->job]), ($this->settings)())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $job = $this->job->fresh();

    expect($job->only(['display_name', 'owner', 'criticality', 'notify_on_success', 'must_succeed_within_hours', 'max_run_minutes', 'muted']))
        ->toBe(['display_name' => 'Nightly backup', 'owner' => 'Ops team', 'criticality' => 'critical', 'notify_on_success' => true, 'must_succeed_within_hours' => 26, 'max_run_minutes' => 90, 'muted' => false])
        ->and($job->label())->toBe('Nightly backup')
        ->and(AuditLog::sole())
        ->event->toBe('updated')
        ->subject_type->toBe('MonitoredSystemCronJob')
        ->user_id->toBe($this->manager->id);
});

it('checks the settings', function () {
    $this->actingAs($this->manager)
        ->patch(route('monitored-sites.cron-jobs.update', [$this->site, $this->job]), ($this->settings)([
            'criticality' => 'extreme', 'must_succeed_within_hours' => 0, 'max_run_minutes' => 99_999,
        ]))
        ->assertSessionHasErrors(['criticality', 'must_succeed_within_hours', 'max_run_minutes']);
});

it('lets only those who may update the site change them', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('monitored-sites.cron-jobs.update', [$this->site, $this->job]), ($this->settings)())
        ->assertForbidden();
});

it('refuses a job of another site', function () {
    $other = MonitoredSystem::factory()->create();

    $this->actingAs($this->manager)
        ->patch(route('monitored-sites.cron-jobs.update', [$other, $this->job]), ($this->settings)())
        ->assertNotFound();
});

it('keeps the settings when beacons report the job', function () {
    $this->job->update(($this->settings)());

    app(CronJobSyncService::class)->sync($this->site, ['jobs' => [['name' => 'backup', 'status' => 'failed', 'exit_code' => 1]]], now());

    expect($this->job->fresh()->only(['display_name', 'criticality', 'status']))
        ->toBe(['display_name' => 'Nightly backup', 'criticality' => 'critical', 'status' => 'failed'])
        ->and(AuditLog::count())->toBe(0);
});

it('records a muted job\'s problems without alerting them', function () {
    $this->job->update(['muted' => true, 'status' => 'failed', 'exit_code' => 2]);

    $changes = app(CronJobAlertService::class)->claimChanges([$this->job->fresh()]);

    expect($changes['problems'])->toBeEmpty()
        ->and($this->job->fresh()->alerted_problem)->toBe('failed')
        ->and(MonitoredSystemCronJobEvent::sole()->type)->toBe('failed');
});

it('gives the site page the settings and the right to change them', function () {
    $this->job->update(($this->settings)(['muted' => true]));

    $this->actingAs($this->manager)
        ->get(route('monitored-sites.show', $this->site))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cronJobs.0.id', $this->job->id)
            ->where('cronJobs.0.display_name', 'Nightly backup')
            ->where('cronJobs.0.criticality', 'critical')
            ->where('cronJobs.0.muted', true)
            ->where('canEditSite', true));
});

it('names the job by its friendly name in alerts', function () {
    $job = MonitoredSystemCronJob::find($this->job->id);
    $job->forceFill(['display_name' => 'Nightly backup', 'status' => 'failed', 'exit_code' => 2])->save();

    expect(app(CronJobAlertService::class)->claimChanges([$job])['problems']->first()->label())->toBe('Nightly backup');
});
