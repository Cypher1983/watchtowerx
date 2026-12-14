<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\User;
use App\Services\Security\SecurityOverviewService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->productionServer = Server::factory()->create([
        'name' => 'prod-web',
        'env_type' => 'Production',
    ]);
    $this->stagingSite = MonitoredSystem::factory()->create([
        'name' => 'Staging portal',
        'env_type' => 'Staging',
        'server_id' => null,
    ]);
});

function createOverviewFinding(MonitoredSystem|Server $subject, array $attributes = []): SecurityFinding
{
    return SecurityFinding::create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->id,
        'source' => 'runtime_version',
        'fingerprint' => Str::uuid()->toString(),
        'severity' => 'medium',
        'title' => 'Outdated Laravel',
        'recommendation' => 'Upgrade Laravel.',
        'first_seen_at' => now()->subDay(),
        'last_seen_at' => now(),
        ...$attributes,
    ]);
}

it('lists every open finding worst first and excludes resolved findings', function () {
    createOverviewFinding($this->productionServer, [
        'fingerprint' => 'critical-server',
        'severity' => 'critical',
        'title' => 'Pending security updates',
    ]);
    createOverviewFinding($this->stagingSite, [
        'fingerprint' => 'medium-site',
        'severity' => 'medium',
        'title' => 'Old PHP',
    ]);
    createOverviewFinding($this->stagingSite, [
        'fingerprint' => 'resolved',
        'severity' => 'high',
        'resolved_at' => now(),
    ]);

    $overview = app(SecurityOverviewService::class)->overview([]);

    expect(collect($overview['findings'])->pluck('title')->all())
        ->toBe(['Pending security updates', 'Old PHP'])
        ->and($overview['counts'])->toBe([
            'low' => 0,
            'medium' => 1,
            'high' => 0,
            'critical' => 1,
        ]);
});

it('filters findings by severity source and environment', function () {
    createOverviewFinding($this->productionServer, [
        'fingerprint' => 'production-runtime',
        'severity' => 'high',
    ]);
    createOverviewFinding($this->stagingSite, [
        'fingerprint' => 'staging-package',
        'source' => 'composer_advisory',
        'severity' => 'critical',
    ]);

    $overview = app(SecurityOverviewService::class)->overview([
        'severity' => 'critical',
        'source' => 'composer_advisory',
        'environment' => 'staging',
    ]);

    expect($overview['findings'])->toHaveCount(1)
        ->and($overview['findings'][0]['subject']['name'])->toBe('Staging portal')
        ->and($overview['findings'][0]['subject']['environment'])->toBe('staging');
});

it('only exposes https links and builds links to the subject pages', function () {
    createOverviewFinding($this->stagingSite, [
        'fingerprint' => 'links',
        'source' => 'composer_advisory',
        'details' => [
            'link' => 'https://example.com/advisory',
            'advisories' => [
                ['advisory_id' => 'PKSA-1', 'link' => 'https://example.com/PKSA-1'],
                ['advisory_id' => 'BAD', 'link' => 'http://example.com/unsafe'],
            ],
        ],
    ]);

    $finding = app(SecurityOverviewService::class)->overview([])['findings'][0];

    expect($finding['link'])->toBe('https://example.com/advisory')
        ->and($finding['advisories'])->toHaveCount(1)
        ->and($finding['subject']['href'])->toContain('/monitored-sites/'.$this->stagingSite->id);
});

it('shows the fleet page only to an admin and denies viewers', function () {
    $this->actingAs($this->admin)
        ->get(route('security.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Security/Index')
            ->where('overview.filters.environment', 'all'));

    $this->actingAs($this->viewer)
        ->get(route('security.index'))
        ->assertForbidden();
});
