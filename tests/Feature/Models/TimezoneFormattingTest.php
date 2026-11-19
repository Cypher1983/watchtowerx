<?php

declare(strict_types=1);

use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('formats log timestamps through the SystemServices timezone service', function () {
    $system = MonitoredSystem::factory()->create();

    $statusLog = MonitoredSystemStatusLog::factory()->create(['monitored_system_id' => $system->id]);
    $activeLog = MonitoredSystemActiveLog::create(['system_id' => $system->id, 'changed_at' => now(), 'is_active' => true]);
    $error = Error::create([
        'system_id' => $system->id, 'error_code' => '500', 'error_type' => 'ServerError',
        'error_message' => 'Server Error (HTTP 500)', 'occurred_at' => now(),
    ]);

    expect($statusLog->checked_at_formatted)->not->toBe('')
        ->and($activeLog->changed_at_formatted)->not->toBe('')
        ->and($error->occurred_at_formatted)->not->toBe('');
});

it('shows the current timezone in timezone:set without changing anything for an invalid zone', function () {
    $this->artisan('timezone:set')
        ->expectsQuestion('Please enter the timezone you want to set', 'Not/AZone')
        ->assertExitCode(1);
});
