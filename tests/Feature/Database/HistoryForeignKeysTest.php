<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

dataset('history foreign keys', [
    'status logs' => ['monitored_system_status_logs', 'monitored_system_id'],
    'errors' => ['errors', 'system_id'],
    'beacon errors' => ['monitored_system_beacon_errors', 'monitored_system_id'],
    'active logs' => ['monitored_system_active_logs', 'system_id'],
    'health logs' => ['health_logs', 'monitored_system_id'],
]);

it('restricts deleting a monitored system that has history', function (string $table, string $column) {
    $fk = collect(Schema::getForeignKeys($table))
        ->first(fn (array $fk) => $fk['columns'] === [$column] && $fk['foreign_table'] === 'monitored_systems');

    expect($fk)->not->toBeNull()
        ->and(strtolower($fk['on_delete']))->toBe('restrict');
})->with('history foreign keys');

it('refuses at the database level to hard delete a system with status logs', function () {
    $system = MonitoredSystem::factory()->create();
    MonitoredSystemStatusLog::factory()->create(['monitored_system_id' => $system->id]);

    expect(fn () => $system->forceDelete())->toThrow(QueryException::class);
    expect(MonitoredSystemStatusLog::count())->toBe(1);
});
