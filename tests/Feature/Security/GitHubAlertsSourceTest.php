<?php

declare(strict_types=1);

use App\Models\GitHubAlertSnapshot;
use App\Models\GitHubRepository;
use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\GitHubAlertsSource;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 10:00:00');
    ConfigService::set('github_integration', true);
    ConfigService::set('github_app_id', 104729);
    ConfigService::set('github_installation_id', 58213307);
    ConfigService::set('github_private_key', github_test_key()['private']);

    $this->repository = githubRepository(1, 'portal');
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'github_repository_id' => $this->repository->id]);
});

function githubRepository(int $id, string $name, array $extra = []): GitHubRepository
{
    return GitHubRepository::create([
        'github_id' => $id, 'name' => $name, 'full_name' => "example-org/{$name}", 'html_url' => "https://github.com/example-org/{$name}",
        'visibility' => 'private', 'default_branch' => 'main', 'pushed_at' => now()->subHour(), ...$extra,
    ]);
}

function alertSnapshot(GitHubRepository $repository, string $tool, array $counts, ?string $on = null): GitHubAlertSnapshot
{
    return GitHubAlertSnapshot::create([
        'github_repository_id' => $repository->id, 'captured_on' => $on ?? today()->toDateString(), 'tool' => $tool,
        'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, ...$counts,
    ]);
}

/**
 * @return array<string, FindingData>
 */
function githubFindings(): array
{
    return collect([...app(GitHubAlertsSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds critical and high alerts of each tool on the linked repository', function () {
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['critical' => 2, 'high' => 3, 'medium' => 7]);
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_CODE_SCANNING, ['high' => 1]);

    $findings = githubFindings();

    expect(array_keys($findings))->toEqualCanonicalizing(['github:dependabot', 'github:code_scanning'])
        ->and($findings['github:dependabot']->subject->is($this->site))->toBeTrue()
        ->and($findings['github:dependabot']->severity)->toBe('critical')
        ->and($findings['github:dependabot']->title)->toBe('Dependabot reports 2 critical and 3 high alerts in example-org/portal')
        ->and($findings['github:dependabot']->recommendation)->toContain('https://github.com/example-org/portal/security/dependabot')
        ->and($findings['github:dependabot']->details)->toMatchArray(['medium' => 7, 'captured_on' => '2026-12-14'])
        ->and($findings['github:code_scanning']->severity)->toBe('high')
        ->and($findings['github:code_scanning']->title)->toBe('Code scanning reports 1 high alert in example-org/portal');
});

it('reads the newest snapshot of each tool', function () {
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['critical' => 4], today()->subDays(2)->toDateString());
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['medium' => 1]);

    expect(githubFindings())->toBe([]);
});

it('finds nothing for old snapshots, archived repositories, inactive sites or medium alerts only', function () {
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['critical' => 1], today()->subDays(8)->toDateString());
    $archived = githubRepository(2, 'old', ['archived' => true]);
    alertSnapshot($archived, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['critical' => 1]);
    MonitoredSystem::factory()->create(['is_active' => true, 'github_repository_id' => $archived->id]);
    $other = githubRepository(3, 'api');
    alertSnapshot($other, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['critical' => 1]);
    MonitoredSystem::factory()->create(['is_active' => false, 'github_repository_id' => $other->id]);
    $quiet = githubRepository(4, 'web');
    alertSnapshot($quiet, GitHubAlertSnapshot::TOOL_CODE_SCANNING, ['medium' => 5, 'low' => 2]);
    MonitoredSystem::factory()->create(['is_active' => true, 'github_repository_id' => $quiet->id]);

    expect(githubFindings())->toBe([]);
});

it('resolves its findings when the GitHub integration is turned off', function () {
    alertSnapshot($this->repository, GitHubAlertSnapshot::TOOL_DEPENDABOT, ['high' => 1]);
    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'github_alerts')->count())->toBe(1);

    ConfigService::set('github_integration', false);
    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'github_alerts')->count())->toBe(0);
});
