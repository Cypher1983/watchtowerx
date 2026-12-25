<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\User;
use App\Services\Security\SecurityFindingService;
use App\Services\Security\SecurityGrade;
use App\Services\Security\SecurityPanelService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 10:00:00');
    $this->server = Server::factory()->create(['name' => 'web-01']);
    $this->site = MonitoredSystem::factory()->create(['name' => 'Portal', 'server_id' => $this->server->id]);
    $this->neighbour = MonitoredSystem::factory()->create(['name' => 'Shop', 'server_id' => $this->server->id]);
    $this->stranger = MonitoredSystem::factory()->create(['name' => 'Elsewhere']);
});

function openFinding(MonitoredSystem|Server $subject, string $severity, string $fingerprint, array $extra = []): SecurityFinding
{
    return SecurityFinding::create([
        'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->id, 'source' => 'runtime_version',
        'fingerprint' => $fingerprint, 'severity' => $severity, 'title' => "Finding {$fingerprint}",
        'first_seen_at' => now()->subDays(2), 'last_seen_at' => now(), ...$extra,
    ]);
}

it('grades a set of findings by its worst ones', function (array $counts, string $grade) {
    expect(SecurityGrade::for($counts))->toBe($grade);
})->with([
    'nothing' => [[], 'A'],
    'low only' => [['low' => 4], 'A'],
    'medium' => [['medium' => 1, 'low' => 2], 'B'],
    'one high' => [['high' => 1, 'medium' => 3], 'C'],
    'three high' => [['high' => 3], 'D'],
    'critical' => [['critical' => 1], 'F'],
]);

it('describes every grade, best first', function () {
    expect(SecurityGrade::legend())->toBe([
        ['grade' => 'A', 'rule' => 'Nothing worse than low'],
        ['grade' => 'B', 'rule' => 'Medium, none high'],
        ['grade' => 'C', 'rule' => '1 or 2 high'],
        ['grade' => 'D', 'rule' => '3 or more high'],
        ['grade' => 'F', 'rule' => 'Any critical'],
    ]);
});

it('says what reaches a better grade', function (array $counts, ?string $step) {
    expect(SecurityGrade::nextStep($counts))->toBe($step);
})->with([
    'nothing' => [[], null],
    'low only' => [['low' => 4], null],
    'one medium' => [['medium' => 1], 'Resolve the medium finding to reach A.'],
    'several medium' => [['medium' => 3, 'low' => 1], 'Resolve all 3 medium findings to reach A.'],
    'high over medium' => [['high' => 1, 'medium' => 3], 'Resolve the high finding to reach B.'],
    'high only' => [['high' => 2], 'Resolve all 2 high findings to reach A.'],
    'three high' => [['high' => 3], 'Resolve 1 of the 3 high findings to reach C.'],
    'five high' => [['high' => 5, 'medium' => 1], 'Resolve 3 of the 5 high findings to reach C.'],
    'critical only' => [['critical' => 1], 'Resolve the critical finding to reach A.'],
    'critical over many high' => [['critical' => 2, 'high' => 4], 'Resolve all 2 critical findings to reach D.'],
]);

it('shows a site its own open findings and its server\'s, worst first', function () {
    openFinding($this->site, 'medium', 'laravel');
    openFinding($this->server, 'high', 'os', ['first_seen_at' => now()->subDays(5)]);
    openFinding($this->site, 'high', 'php');
    openFinding($this->site, 'critical', 'debug', ['resolved_at' => now()]);
    openFinding($this->neighbour, 'critical', 'other-site');
    openFinding($this->stranger, 'critical', 'elsewhere');

    $panel = app(SecurityPanelService::class)->forSite($this->site);

    expect(collect($panel['findings'])->pluck('title')->all())->toBe(['Finding os', 'Finding php', 'Finding laravel'])
        ->and($panel['counts'])->toBe(['critical' => 0, 'high' => 2, 'medium' => 1, 'low' => 0])
        ->and($panel['grade'])->toBe('C')
        ->and($panel['findings'][0]['subject'])->toBe(['type' => 'server', 'id' => $this->server->id, 'name' => 'web-01'])
        ->and($panel['findings'][0]['source_label'])->toBe('Software version');
});

it('shows a server its own open findings and its sites\'', function () {
    openFinding($this->server, 'medium', 'reboot');
    openFinding($this->site, 'low', 'beaconx');
    openFinding($this->neighbour, 'critical', 'debug');
    openFinding($this->stranger, 'critical', 'elsewhere');

    $panel = app(SecurityPanelService::class)->forServer($this->server);

    expect(collect($panel['findings'])->pluck('subject.name')->all())->toBe(['Shop', 'web-01', 'Portal'])
        ->and($panel['grade'])->toBe('F');
});

it('explains the grade, and whether the server or its sites count towards it', function () {
    openFinding($this->server, 'high', 'os');
    openFinding($this->site, 'medium', 'laravel');
    $service = app(SecurityPanelService::class);

    expect($service->forSite($this->site)['legend'])->toBe([
        'grades' => SecurityGrade::legend(),
        'next_step' => 'Resolve the high finding to reach B.',
        'includes_related' => true,
    ])
        ->and($service->forServer($this->server)['legend']['includes_related'])->toBeTrue()
        ->and($service->forSite(MonitoredSystem::factory()->create(['server_id' => null]))['legend']['includes_related'])->toBeFalse()
        ->and($service->forServer(Server::factory()->create())['legend'])->toMatchArray(['next_step' => null, 'includes_related' => false]);
});

it('keeps only the links and advisories the page shows from the details', function () {
    openFinding($this->site, 'high', 'composer:vendor/package', [
        'source' => 'composer_advisory',
        'details' => ['version' => 'v1.0.0', 'advisories' => [['advisory_id' => 'PKSA-1', 'title' => 'XSS', 'link' => 'https://example.com/a', 'cve' => null, 'severity' => 'high']]],
    ]);

    $finding = app(SecurityPanelService::class)->forSite($this->site)['findings'][0];

    expect($finding['advisories'])->toHaveCount(1)
        ->and($finding['link'])->toBeNull()
        ->and($finding)->not->toHaveKey('details');
});

it('tells when the findings were last evaluated', function () {
    expect(app(SecurityPanelService::class)->forSite($this->site)['evaluated_at'])->toBeNull();

    app(SecurityFindingService::class)->evaluate();

    expect(Cache::get(SecurityFindingService::EVALUATED_AT_CACHE_KEY))->toBe(now()->toIso8601String())
        ->and(app(SecurityPanelService::class)->forSite($this->site)['evaluated_at'])->toBe(now()->toIso8601String());
});

it('gives the site and server pages their findings', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    openFinding($this->server, 'high', 'os');

    $this->actingAs($viewer)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (Assert $page) => $page->component('MonitoredSites/Show')
            ->where('securityFindings.grade', 'C')
            ->has('securityFindings.legend.grades', 5)
            ->where('securityFindings.findings.0.title', 'Finding os'));

    $this->actingAs($viewer)->get(route('servers.show', $this->server))
        ->assertInertia(fn (Assert $page) => $page->component('Servers/Show')
            ->where('securityFindings.counts.high', 1)
            ->where('securityFindings.legend.next_step', 'Resolve the high finding to reach A.'));
});
