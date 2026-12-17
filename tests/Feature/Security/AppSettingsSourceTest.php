<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\AppSettingsSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['url' => 'https://portal.example.com', 'is_active' => true, 'enable_beaconx_monitoring' => true, 'isp_id' => null]);
});

const SOUND_PHP = ['sapi' => 'cli', 'expose_php' => true, 'display_errors' => true, 'allow_url_include' => false, 'allow_url_fopen' => true, 'open_basedir' => false];
const SOUND_SESSION = ['driver' => 'database', 'secure' => true, 'http_only' => true, 'same_site' => 'lax', 'encrypt' => false, 'lifetime' => 120, 'expire_on_close' => false];

/**
 * @param  array<string, mixed>  $security
 */
function reportAppSettings(MonitoredSystem $site, array $security): void
{
    $facts = ['runtime' => ['php' => '8.4.1'], 'security' => $security];

    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => $facts,
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

/**
 * @return array<string, FindingData>
 */
function appSettingsFindings(): array
{
    return collect([...app(AppSettingsSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds nothing in sound settings, and ignores the CLI display_errors', function () {
    reportAppSettings($this->site, ['php_config' => SOUND_PHP, 'session_config' => SOUND_SESSION]);

    expect(appSettingsFindings())->toBe([]);
});

it('rates the PHP and session settings', function (array $security, string $fingerprint, string $severity) {
    reportAppSettings($this->site, $security + ['php_config' => SOUND_PHP, 'session_config' => SOUND_SESSION]);

    $findings = appSettingsFindings();

    expect(array_keys($findings))->toBe([$fingerprint])
        ->and($findings[$fingerprint]->severity)->toBe($severity);
})->with([
    'allow_url_include' => [['php_config' => ['allow_url_include' => true] + SOUND_PHP], 'php:allow_url_include', 'high'],
    'display_errors from FPM' => [['php_config' => ['sapi' => 'fpm-fcgi'] + SOUND_PHP], 'php:display_errors', 'medium'],
    'secure cookie unset' => [['session_config' => ['secure' => null] + SOUND_SESSION], 'session:secure', 'medium'],
    'secure cookie off' => [['session_config' => ['secure' => false] + SOUND_SESSION], 'session:secure', 'medium'],
    'http_only off' => [['session_config' => ['http_only' => false] + SOUND_SESSION], 'session:http_only', 'medium'],
    'SameSite none' => [['session_config' => ['same_site' => 'none'] + SOUND_SESSION], 'session:same_site', 'low'],
]);

it('does not ask a plain http site for a secure cookie', function () {
    $this->site->update(['url' => 'http://intranet.example.com']);
    reportAppSettings($this->site, ['php_config' => SOUND_PHP, 'session_config' => ['secure' => null] + SOUND_SESSION]);

    expect(appSettingsFindings())->toBe([]);
});

it('finds nothing for agents older than BeaconX 9.4', function () {
    reportAppSettings($this->site, ['debug_mode' => false]);

    expect(appSettingsFindings())->toBe([]);
});
