<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->system = MonitoredSystem::factory()->create([
        'url' => 'https://93.184.216.34',
        'type' => 'Website',
        'is_active' => true,
        'http_checks_enabled' => true,
        'http_online' => true,
        'is_online' => true,
        'status' => 'Up',
        'consecutive_failures' => 0,
        'notes' => 'Hosted by Acme, call Bob before restarts',
    ]);
});

function probeWith(MonitoredSystem $system, int $status): MonitoredSystem
{
    Http::fake(['93.184.216.34*' => Http::response('', $status)]);
    app(UrlMonitorService::class)->monitorSite($system->fresh());

    return $system->fresh();
}

it('records a failed check in last_error and leaves the notes alone', function () {
    $system = probeWith($this->system, 404);

    expect($system->last_error)->toBe('Client Error (HTTP 404)')
        ->and($system->notes)->toBe('Hosted by Acme, call Bob before restarts');
});

it('clears last_error on a successful check and keeps the notes', function () {
    $this->system->update(['last_error' => 'Connection refused']);

    $system = probeWith($this->system, 200);

    expect($system->last_error)->toBeNull()
        ->and($system->notes)->toBe('Hosted by Acme, call Bob before restarts');
});

it('moves probe errors out of notes and leaves user notes untouched', function () {
    $migration = require database_path('migrations/2026_11_20_000005_move_probe_errors_out_of_notes.php');
    $longError = 'Connection error: cURL error 35: '.str_repeat('x', 200);
    $rows = [
        'Server Error (HTTP 500)' => [null, 'Server Error (HTTP 500)'],
        'Client Error (HTTP 404)' => [null, 'Client Error (HTTP 404)'],
        'HTTP 302' => [null, 'HTTP 302'],
        'Connection refused' => [null, 'Connection refused'],
        'Transient check failure' => [null, 'Transient check failure'],
        $longError => [null, $longError],
        'Blocked: URL does not resolve to a public address' => [null, 'Blocked: URL does not resolve to a public address'],
        'Server Error (HTTP 500) - see ticket 12' => ['Server Error (HTTP 500) - see ticket 12', null],
        'Owned by the finance team' => ['Owned by the finance team', null],
    ];

    $ids = collect($rows)->keys()->mapWithKeys(fn (string $notes) => [
        $notes => MonitoredSystem::factory()->create()->id,
    ]);
    $ids->each(fn (int $id, string $notes) => DB::table('monitored_systems')->where('id', $id)->update(['notes' => $notes]));

    $migration->up();
    $migration->up();

    foreach ($rows as $original => [$notes, $lastError]) {
        $system = MonitoredSystem::find($ids[$original]);
        expect($system->notes)->toBe($notes)
            ->and($system->last_error)->toBe($lastError);
    }
});
