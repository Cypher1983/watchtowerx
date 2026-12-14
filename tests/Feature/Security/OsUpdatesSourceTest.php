<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\OsUpdatesSource;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->server = Server::factory()->create(['name' => 'web-01']);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Portal', 'is_active' => true, 'enable_beaconx_monitoring' => true, 'server_id' => $this->server->id,
    ]);
});

function reportUpdates(MonitoredSystem $site, array $updates, ?CarbonInterface $at = null): void
{
    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($updates)), 'facts' => ['runtime' => ['php' => '8.4.1'], 'os_updates' => $updates],
        'first_seen_at' => $at ?? now(), 'last_seen_at' => $at ?? now(),
    ]);
}

/**
 * @return array<string, FindingData>
 */
function osFindings(): array
{
    return collect([...app(OsUpdatesSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds pending security updates and a pending reboot on the server', function () {
    reportUpdates($this->site, ['pending' => 12, 'security' => 3, 'reboot_required' => true, 'checked_at' => '2026-12-14T06:00:00Z']);

    $findings = osFindings();

    expect(array_keys($findings))->toBe(['pending_updates', 'reboot_required'])
        ->and($findings['pending_updates']->subject->is($this->server))->toBeTrue()
        ->and($findings['pending_updates']->severity)->toBe('high')
        ->and($findings['pending_updates']->title)->toBe('3 security updates are waiting to be installed')
        ->and($findings['pending_updates']->details)->toMatchArray(['pending' => 12, 'security' => 3, 'reported_by' => 'Portal'])
        ->and($findings['reboot_required']->severity)->toBe('medium')
        ->and($findings['reboot_required']->subject->is($this->server))->toBeTrue();
});

it('finds other pending updates as low', function () {
    reportUpdates($this->site, ['pending' => 1, 'security' => 0, 'reboot_required' => false]);

    $findings = osFindings();

    expect(array_keys($findings))->toBe(['pending_updates'])
        ->and($findings['pending_updates']->severity)->toBe('low')
        ->and($findings['pending_updates']->title)->toBe('1 OS update is waiting to be installed');
});

it('finds nothing on an up-to-date server or a report older than a week', function () {
    reportUpdates($this->site, ['pending' => 0, 'security' => 0, 'reboot_required' => false]);

    expect(osFindings())->toBe([]);

    $this->site->agentSnapshots()->delete();
    reportUpdates($this->site, ['pending' => 5, 'security' => 5], now()->subDays(8));

    expect(osFindings())->toBe([]);
});
