<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Services\Security\Sources\ExpirySource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 10:00:00');
    $this->site = MonitoredSystem::factory()->create(['is_active' => true]);
});

it('finds a certificate or domain that expires within two weeks or has lapsed', function (string $column, string $expiresAt, ?string $severity, ?string $title) {
    $this->site->update([$column => $expiresAt]);

    $findings = [...app(ExpirySource::class)->collect()];

    if ($severity === null) {
        expect($findings)->toBe([]);

        return;
    }

    expect($findings)->toHaveCount(1)
        ->and($findings[0]->severity)->toBe($severity)
        ->and($findings[0]->title)->toBe($title)
        ->and($findings[0]->fingerprint)->toBe($column === 'ssl_expires_at' ? 'ssl' : 'domain');
})->with([
    'certificate in 10 days' => ['ssl_expires_at', '2026-12-24 12:00:00', 'high', 'The certificate expires in 10 days (24 Dec 2026)'],
    'certificate in a day' => ['ssl_expires_at', '2026-12-15 12:00:00', 'high', 'The certificate expires in 1 day (15 Dec 2026)'],
    'certificate today' => ['ssl_expires_at', '2026-12-14 18:00:00', 'high', 'The certificate expires today'],
    'certificate lapsed' => ['ssl_expires_at', '2026-12-10 12:00:00', 'critical', 'The certificate expired on 10 Dec 2026'],
    'domain in 14 days' => ['domain_expires_at', '2026-12-28 12:00:00', 'high', 'The domain expires in 14 days (28 Dec 2026)'],
    'domain in a month' => ['domain_expires_at', '2027-01-14 12:00:00', null, null],
]);

it('skips inactive sites, and resolves the finding once renewed', function () {
    $this->site->update(['ssl_expires_at' => '2026-12-20 12:00:00']);
    MonitoredSystem::factory()->create(['is_active' => false, 'domain_expires_at' => '2026-12-20 12:00:00']);

    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'expiry')->sole()->subject_id)->toBe($this->site->id);

    $this->site->update(['ssl_expires_at' => '2027-03-20 12:00:00']);
    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'expiry')->count())->toBe(0);
});
