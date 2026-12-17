<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['name' => 'Customer portal', 'isp_id' => null, 'server_id' => null]);
    $this->server = Server::factory()->create(['name' => 'prod-web']);
});

function alertFinding(MonitoredSystem|Server $subject, array $attributes = []): SecurityFinding
{
    return SecurityFinding::create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->id,
        'source' => 'debug_mode',
        'fingerprint' => Str::uuid()->toString(),
        'severity' => 'high',
        'title' => 'Debug mode is on in production',
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        ...$attributes,
    ]);
}

it('lets admins turn security alerts on and off in Settings, off to start', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    expect(is_feature_enabled('security_alerts'))->toBeFalse();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'security_alerts'))->assertRedirect();
    expect(is_feature_enabled('security_alerts'))->toBeTrue();

    $this->actingAs($admin)->patch(route('settings.toggle-generic', 'security_alerts'));
    expect(is_feature_enabled('security_alerts'))->toBeFalse();
});
