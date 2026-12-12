<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    $this->site = fn (string $name, string $env = 'Production') => MonitoredSystem::factory()->create([
        'name' => $name, 'env_type' => $env, 'is_active' => true, 'status' => 'Up', 'is_online' => true,
        'enable_beaconx_monitoring' => false,
    ]);

    $this->job = fn (MonitoredSystem $system, string $name, array $attributes = []) => $system->cronJobs()->create($attributes + [
        'name' => $name, 'status' => 'success', 'started_at' => now()->subHour(), 'last_reported_at' => now(),
    ]);
});

it('names the cron jobs that need attention on each system, and only those', function () {
    $shop = ($this->site)('Shop');
    ($this->job)($shop, 'reports', ['overdue' => true]);
    ($this->job)($shop, 'backup', ['status' => 'failed']);
    ($this->job)($shop, 'cleanup');

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('systems.0.cron.problems', [
                ['name' => 'backup', 'problem' => 'failed'],
                ['name' => 'reports', 'problem' => 'overdue'],
            ])
            ->missing('systems.0.cron_jobs'));
});

it('counts the cron jobs and those needing attention in the environment shown', function () {
    $shop = ($this->site)('Shop');
    ($this->job)($shop, 'backup', ['status' => 'interrupted']);
    ($this->job)($shop, 'cleanup');
    ($this->job)(($this->site)('Blog'), 'reports', ['overdue' => true]);
    ($this->job)(($this->site)('Stage shop', 'Staging'), 'backup', ['status' => 'failed']);

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.cron_jobs_total', 3)
            ->where('summary.cron_jobs_needing_attention', 2));

    $this->actingAs($this->admin)->get(route('dashboard', ['env' => 'staging']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.cron_jobs_total', 1)
            ->where('summary.cron_jobs_needing_attention', 1));
});

it('gives a system without cron problems an empty list', function () {
    ($this->job)(($this->site)('Shop'), 'cleanup');

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('systems.0.cron.problems', []));
});

it('lists systems with cron problems after the agent-pending ones, before the healthy ones', function () {
    ($this->site)('Alpha');
    $shop = ($this->site)('Shop');
    ($this->job)($shop, 'backup', ['status' => 'failed']);
    MonitoredSystem::factory()->create([
        'name' => 'Zulu', 'env_type' => 'Production', 'is_active' => true,
        'status' => 'Down', 'is_online' => false, 'http_online' => false, 'enable_beaconx_monitoring' => false,
    ]);

    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('systems.0.name', 'Zulu')
            ->where('systems.1.name', 'Shop')
            ->where('systems.2.name', 'Alpha'));
});
