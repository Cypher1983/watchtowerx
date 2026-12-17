<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\ExposedFilesSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true, 'isp_id' => null]);
});

/**
 * @param  array<string, mixed>  $exposed
 */
function reportExposedFiles(MonitoredSystem $site, array $exposed): void
{
    $facts = ['runtime' => ['php' => '8.4.1'], 'security' => ['exposed_files' => $exposed]];

    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => $facts,
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

/**
 * @return array<string, FindingData>
 */
function exposedFilesFindings(): array
{
    return collect([...app(ExposedFilesSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds a .env every user on the server can read', function () {
    reportExposedFiles($this->site, ['env_mode' => '0644', 'env_world_readable' => true, 'public_files' => []]);

    expect(exposedFilesFindings()['env:world_readable'])
        ->severity->toBe('high')
        ->title->toBe('Every user on the server can read the .env file')
        ->details->toBe(['mode' => '0644']);
});

it('finds each risky file in public/, as severe as what it may hold', function () {
    reportExposedFiles($this->site, ['env_mode' => '0640', 'env_world_readable' => false, 'public_files' => [
        '.env.backup', '.git', 'Backup.SQL', 'phpinfo.php', 'site.tar.gz', 'composer.lock', 'error_log',
    ]]);

    expect(collect(exposedFilesFindings())->map->severity->all())->toBe([
        'public:.env.backup' => 'critical',
        'public:.git' => 'critical',
        'public:Backup.SQL' => 'critical',
        'public:phpinfo.php' => 'high',
        'public:site.tar.gz' => 'high',
        'public:composer.lock' => 'medium',
        'public:error_log' => 'medium',
    ])->and(exposedFilesFindings()['public:.git']->title)->toBe('public/.git can be downloaded by anyone');
});

it('hashes a name too long for the fingerprint', function () {
    $name = str_repeat('a', 200).'.zip';
    reportExposedFiles($this->site, ['env_mode' => null, 'env_world_readable' => null, 'public_files' => [$name]]);

    expect(array_keys(exposedFilesFindings()))->toBe(['public:sha1:'.sha1($name)]);
});

it('finds nothing in a safe report or one from an older agent', function (array $facts) {
    $this->site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => ['runtime' => ['php' => '8.4.1'], ...$facts],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    expect(exposedFilesFindings())->toBe([]);
})->with([
    'safe' => [['security' => ['exposed_files' => ['env_mode' => '0640', 'env_world_readable' => false, 'public_files' => []]]]],
    'older agent' => [['security' => ['debug_mode' => false]]],
]);
