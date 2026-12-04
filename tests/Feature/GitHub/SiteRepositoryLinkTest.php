<?php

declare(strict_types=1);

use App\Models\GitHubRepository;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->isp = Isp::factory()->create();

    $this->repository = fn (string $name, array $extra = []) => GitHubRepository::create([
        'github_id' => crc32($name),
        'name' => $name,
        'full_name' => "example-org/{$name}",
        'html_url' => "https://github.com/example-org/{$name}",
        'visibility' => 'private',
        'default_branch' => 'main',
        ...$extra,
    ]);
});

it('links a new site to a repository', function () {
    $repository = ($this->repository)('payments-api');

    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Payments API',
        'url' => 'https://93.184.216.34',
        'isp_id' => $this->isp->id,
        'github_repository_id' => $repository->id,
    ])->assertSessionHasNoErrors();

    expect(MonitoredSystem::where('name', 'Payments API')->sole()->githubRepository->is($repository))->toBeTrue();
});

it('changes and clears the link when a site is updated', function () {
    $old = ($this->repository)('old-app');
    $new = ($this->repository)('new-app');
    $site = MonitoredSystem::factory()->create(['isp_id' => $this->isp->id, 'github_repository_id' => $old->id]);
    $payload = ['name' => $site->name, 'url' => 'https://93.184.216.35', 'isp_id' => $this->isp->id];

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $site), [...$payload, 'github_repository_id' => $new->id])
        ->assertSessionHasNoErrors();
    expect($site->fresh()->github_repository_id)->toBe($new->id);

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $site), [...$payload, 'github_repository_id' => ''])
        ->assertSessionHasNoErrors();
    expect($site->fresh()->github_repository_id)->toBeNull();
});

it('rejects a repository that is gone from GitHub or never existed', function () {
    $gone = tap(($this->repository)('gone'))->delete();

    foreach ([$gone->id, 999999] as $id) {
        $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
            'name' => 'Payments API',
            'url' => 'https://93.184.216.34',
            'isp_id' => $this->isp->id,
            'github_repository_id' => $id,
        ])->assertSessionHasErrors('github_repository_id');
    }
});

it('offers the synced repositories on the site forms, archived ones last', function () {
    ($this->repository)('zeta');
    ($this->repository)('alpha', ['archived' => true]);
    ($this->repository)('beta');
    $site = MonitoredSystem::factory()->create(['isp_id' => $this->isp->id]);

    $this->actingAs($this->admin)->get(route('monitored-sites.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('githubRepositories.0.full_name', 'example-org/beta')
            ->where('githubRepositories.2.full_name', 'example-org/alpha'));

    $this->actingAs($this->admin)->get(route('monitored-sites.edit', $site))
        ->assertInertia(fn (Assert $page) => $page->has('githubRepositories', 3));
});

it('keeps the repository when a linked site is removed', function () {
    $repository = ($this->repository)('payments-api');
    MonitoredSystem::factory()->create(['isp_id' => $this->isp->id, 'github_repository_id' => $repository->id])->delete();

    expect($repository->fresh())->not->toBeNull();
});
