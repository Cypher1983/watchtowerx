<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->site = MonitoredSystem::factory()->create();
});

function maintenanceUpdate(MonitoredSystem $site, array $window): array
{
    return [
        'name' => $site->name,
        'url' => $site->url,
        'isp_id' => Isp::factory()->create()->id,
        'http_checks_enabled' => false,
        ...$window,
    ];
}

it('stores the exact instant the browser sent, whatever its offset', function () {
    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $this->site), maintenanceUpdate($this->site, [
        'maintenance_starts_at' => '2026-11-20T10:00:00+02:00',
        'maintenance_ends_at' => '2026-11-20T10:30:00.000Z',
    ]))->assertSessionHasNoErrors();

    $site = $this->site->fresh();

    expect($site->maintenance_starts_at->getTimestamp())->toBe(strtotime('2026-11-20T08:00:00Z'))
        ->and($site->maintenance_ends_at->getTimestamp())->toBe(strtotime('2026-11-20T10:30:00Z'));
});

it('keeps the window unchanged when it is saved again as served', function () {
    $this->site->update(['maintenance_starts_at' => '2026-11-20 08:00:00', 'maintenance_ends_at' => '2026-11-20 09:00:00']);
    $served = $this->site->fresh()->toArray();

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $this->site), maintenanceUpdate($this->site, [
        'maintenance_starts_at' => $served['maintenance_starts_at'],
        'maintenance_ends_at' => $served['maintenance_ends_at'],
    ]))->assertSessionHasNoErrors();

    expect($this->site->fresh()->toArray())
        ->maintenance_starts_at->toBe($served['maintenance_starts_at'])
        ->maintenance_ends_at->toBe($served['maintenance_ends_at']);
});
