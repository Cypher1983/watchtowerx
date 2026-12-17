<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;
use App\Services\Security\SecurityFindingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A source that returns whatever the test put in it, or throws.
 */
class FakeFindingSource implements FindingSource
{
    /** @var list<FindingData> */
    public array $findings = [];

    public bool $fails = false;

    public function __construct(private readonly string $name = 'fake') {}

    public function name(): string
    {
        return $this->name;
    }

    public function collect(): iterable
    {
        if ($this->fails) {
            throw new RuntimeException('lookup failed');
        }

        return $this->findings;
    }
}

beforeEach(function () {
    $this->travelTo('2026-12-14 10:00:00');
    $this->site = MonitoredSystem::factory()->create(['name' => 'Portal']);
    $this->server = Server::factory()->create(['name' => 'web-01']);
    $this->source = new FakeFindingSource;
    $this->service = new SecurityFindingService([$this->source]);
});

function securityFinding(MonitoredSystem|Server $subject, string $fingerprint = 'php', string $severity = 'high', string $title = 'PHP 8.1 is end of life'): FindingData
{
    return new FindingData($subject, $fingerprint, $severity, $title, 'Upgrade to PHP 8.4', ['version' => '8.1.2']);
}

it('opens a finding for a site and a server', function () {
    $this->source->findings = [securityFinding($this->site), securityFinding($this->server, 'reboot', 'medium', 'Reboot required')];

    expect($this->service->evaluate())->toMatchArray(['opened' => 2, 'reopened' => 0, 'resolved' => 0, 'failed' => []]);

    $site = SecurityFinding::where('subject_type', 'site')->sole();
    expect($site->subject->is($this->site))->toBeTrue()
        ->and($site->source)->toBe('fake')
        ->and($site->severity)->toBe('high')
        ->and($site->recommendation)->toBe('Upgrade to PHP 8.4')
        ->and($site->details)->toBe(['version' => '8.1.2'])
        ->and($site->first_seen_at->toDateTimeString())->toBe('2026-12-14 10:00:00')
        ->and($site->isOpen())->toBeTrue()
        ->and(SecurityFinding::where('subject_type', 'server')->sole()->subject->is($this->server))->toBeTrue();
});

it('refreshes a finding seen again and keeps when it was first seen', function () {
    $this->source->findings = [securityFinding($this->site)];
    $this->service->evaluate();

    $this->travel(1)->hour();
    $this->source->findings = [securityFinding($this->site, severity: 'critical', title: 'PHP 8.1 is end of life since 2025')];

    expect($this->service->evaluate())->toMatchArray(['opened' => 0, 'reopened' => 0, 'resolved' => 0]);

    $row = SecurityFinding::sole();
    expect($row->severity)->toBe('critical')
        ->and($row->title)->toBe('PHP 8.1 is end of life since 2025')
        ->and($row->first_seen_at->toDateTimeString())->toBe('2026-12-14 10:00:00')
        ->and($row->last_seen_at->toDateTimeString())->toBe('2026-12-14 11:00:00');
});

it('touches the last seen time of an unchanged finding', function () {
    $this->source->findings = [securityFinding($this->site)];
    $this->service->evaluate();

    $this->travel(1)->hour();
    $this->service->evaluate();

    expect(SecurityFinding::sole()->last_seen_at->toDateTimeString())->toBe('2026-12-14 11:00:00');
});

it('resolves a finding the source no longer returns, keeping the row', function () {
    $this->source->findings = [securityFinding($this->site), securityFinding($this->server, 'reboot')];
    $this->service->evaluate();

    $this->travel(1)->hour();
    $this->source->findings = [securityFinding($this->server, 'reboot')];

    expect($this->service->evaluate())->toMatchArray(['resolved' => 1]);

    $resolved = SecurityFinding::where('subject_type', 'site')->sole();
    expect($resolved->resolved_at->toDateTimeString())->toBe('2026-12-14 11:00:00')
        ->and(SecurityFinding::open()->count())->toBe(1)
        ->and(SecurityFinding::count())->toBe(2);
});

it('reopens a resolved finding that comes back, so it alerts again', function () {
    $this->source->findings = [securityFinding($this->site)];
    $this->service->evaluate();
    SecurityFinding::query()->update(['alerted_at' => now()]);

    $this->source->findings = [];
    $this->service->evaluate();

    $this->travel(1)->day();
    $this->source->findings = [securityFinding($this->site)];

    expect($this->service->evaluate())->toMatchArray(['opened' => 0, 'reopened' => 1]);

    $row = SecurityFinding::sole();
    expect($row->isOpen())->toBeTrue()
        ->and($row->reopened_count)->toBe(1)
        ->and($row->alerted_at)->toBeNull()
        ->and($row->first_seen_at->toDateTimeString())->toBe('2026-12-14 10:00:00');
});

it('leaves the findings of other sources alone', function () {
    $other = new FakeFindingSource('other');
    $other->findings = [securityFinding($this->site)];
    $service = new SecurityFindingService([$this->source, $other]);
    $service->evaluate();

    $other->findings = [];
    $this->source->findings = [securityFinding($this->site)];
    $service->evaluate();

    expect(SecurityFinding::open()->pluck('source')->all())->toBe(['fake']);
});

it('keeps the findings of a source that fails, and reports it', function () {
    $this->source->findings = [securityFinding($this->site)];
    $this->service->evaluate();

    $this->source->fails = true;

    expect($this->service->evaluate())->toMatchArray(['resolved' => 0, 'failed' => ['fake']])
        ->and(SecurityFinding::sole()->isOpen())->toBeTrue();
});

it('records a finding returned twice in one run once', function () {
    $this->source->findings = [securityFinding($this->site), securityFinding($this->site, title: 'Second copy')];

    expect($this->service->evaluate())->toMatchArray(['opened' => 1])
        ->and(SecurityFinding::sole()->title)->toBe('PHP 8.1 is end of life');
});

it('hashes a fingerprint too long for the column', function () {
    $long = str_repeat('a', 300);
    $this->source->findings = [securityFinding($this->site, $long)];
    $this->service->evaluate();
    $this->service->evaluate();

    expect(SecurityFinding::sole()->fingerprint)->toBe('sha1:'.sha1($long));
});

it('refuses an unknown severity', function () {
    securityFinding($this->site, severity: 'urgent');
})->throws(InvalidArgumentException::class);

it('filters findings by severity', function () {
    $this->source->findings = [
        securityFinding($this->site, 'a', 'low'),
        securityFinding($this->site, 'b', 'medium'),
        securityFinding($this->site, 'c', 'high'),
        securityFinding($this->site, 'd', 'critical'),
    ];
    $this->service->evaluate();

    expect(SecurityFinding::atLeast('high')->orderBy('fingerprint')->pluck('fingerprint')->all())->toBe(['c', 'd']);
});

it('reports the totals from the command and fails when a source failed', function () {
    $this->source->findings = [securityFinding($this->site)];
    $this->app->instance(SecurityFindingService::class, $this->service);

    $this->artisan('security:evaluate')
        ->expectsOutputToContain('1 findings opened, 0 reopened, 0 resolved, 0 alerted.')
        ->assertSuccessful();

    $this->source->fails = true;

    $this->artisan('security:evaluate')
        ->expectsOutputToContain('Sources that failed: fake.')
        ->assertFailed();
});

it('runs with the registered sources', function () {
    $this->artisan('security:evaluate')->assertSuccessful();
});

it('is allowlisted and scheduled every hour', function () {
    expect(ScheduledTask::ALLOWED_COMMANDS)->toContain('security:evaluate')
        ->and(ScheduledTask::where('command', 'security:evaluate')->value('cron_expression'))->toBe('15 * * * *');
});
