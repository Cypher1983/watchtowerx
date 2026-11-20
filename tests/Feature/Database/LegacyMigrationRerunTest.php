<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function legacyMigration(string $file): object
{
    return require database_path("migrations/{$file}.php");
}

it('keeps existing health logs when the create migration runs again', function () {
    $log = HealthLog::factory()->create();

    legacyMigration('2026_01_23_204331_create_health_logs_table')->up();

    expect(HealthLog::whereKey($log->id)->exists())->toBeTrue();
});

it('keeps beacon tokens when the api_token migration runs again', function () {
    $system = MonitoredSystem::factory()->create();
    $token = $system->generateApiToken();

    legacyMigration('2026_01_23_203547_alter_api_token_column_length_in_monitored_systems_table')->up();

    expect($system->fresh()->hasValidToken($token))->toBeTrue()
        ->and(strlen($token))->toBeGreaterThan(64);
});
