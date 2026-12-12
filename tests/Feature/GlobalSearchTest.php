<?php

declare(strict_types=1);

use App\Models\GitHubRepository;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use App\Services\GlobalSearchService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    $isp = Isp::factory()->create(['name' => 'Shopnet Fibre', 'code' => 'SNF']);
    $this->server = Server::factory()->create(['name' => 'web-01', 'hostname' => 'web01.example.test', 'ip_addresses' => ['10.20.30.40']]);
    MonitoredSystem::factory()->create(['name' => 'Shop Admin', 'url' => 'https://admin.example.test', 'is_active' => true, 'is_online' => true, 'isp_id' => $isp->id]);
    MonitoredSystem::factory()->create(['name' => 'Shop', 'url' => 'https://shop.example.test', 'is_active' => true, 'is_online' => false,
        'server_id' => $this->server->id, 'isp_id' => $isp->id, 'last_downtime_at' => now()->subMinutes(10)]);
    MonitoredSystem::factory()->create(['name' => 'Shop Legacy', 'url' => 'https://old.example.test', 'is_active' => false, 'is_online' => false, 'isp_id' => $isp->id]);
    MonitoredSystem::factory()->create(['name' => 'Blog', 'url' => 'https://blog.example.test', 'is_active' => true, 'is_online' => true, 'isp_id' => $isp->id]);
    GitHubRepository::create([
        'github_id' => 77, 'name' => 'shop-api', 'full_name' => 'example-org/shop-api',
        'html_url' => 'https://github.com/example-org/shop-api', 'visibility' => 'private', 'default_branch' => 'main',
    ]);
});

/** @return array<string, list<string>> group key => titles */
function searchTitles(array $groups): array
{
    return collect($groups)->mapWithKeys(fn (array $group) => [$group['key'] => array_column($group['items'], 'title')])->all();
}

it('finds sites, ISPs and repositories by part of their name, sites down first and paused last', function () {
    $groups = $this->actingAs($this->admin)->getJson(route('search', ['q' => 'SHOP']))
        ->assertOk()->json('groups');

    expect(searchTitles($groups))->toBe([
        'sites' => ['Shop', 'Shop Admin', 'Shop Legacy'],
        'isps' => ['Shopnet Fibre'],
        'repos' => ['example-org/shop-api'],
    ])
        ->and($groups[0]['items'][0])->toMatchArray([
            'status' => 'down',
            'detail' => 'https://shop.example.test',
            'url' => route('monitored-sites.show', MonitoredSystem::where('name', 'Shop')->value('id')),
        ]);
});

it('finds a server by its hostname or address, marked down while a site on it is down', function () {
    foreach (['web01.example', '10.20.30'] as $term) {
        $groups = $this->actingAs($this->admin)->getJson(route('search', ['q' => $term]))->json('groups');

        expect(searchTitles($groups))->toBe(['servers' => ['web-01']])
            ->and($groups[0]['items'][0]['status'])->toBe('down')
            ->and($groups[0]['items'][0]['url'])->toBe(route('servers.show', $this->server));
    }
});

it('finds sites by address too', function () {
    expect(searchTitles($this->actingAs($this->admin)->getJson(route('search', ['q' => 'blog.example']))->json('groups')))
        ->toBe(['sites' => ['Blog']]);
});

it('leaves out what the user may not see', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $nobody = User::factory()->create();

    expect(array_keys(searchTitles($this->actingAs($viewer)->getJson(route('search', ['q' => 'shop']))->json('groups'))))
        ->toBe(['sites', 'isps'])
        ->and($this->actingAs($nobody)->getJson(route('search', ['q' => 'shop']))->json('groups'))->toBe([])
        ->and($this->actingAs($nobody)->getJson(route('search'))->json('groups'))->toBe([]);
});

it('lists the sites down right now before anything is typed', function () {
    expect(searchTitles($this->actingAs($this->admin)->getJson(route('search', ['q' => '  ']))->json('groups')))
        ->toBe(['attention' => ['Shop']]);

    MonitoredSystem::query()->update(['is_online' => true]);

    expect($this->actingAs($this->admin)->getJson(route('search'))->json('groups'))->toBe([]);
});

it('takes the term literally, wildcards included', function () {
    expect($this->actingAs($this->admin)->getJson(route('search', ['q' => '%']))->json('groups'))->toBe([])
        ->and($this->actingAs($this->admin)->getJson(route('search', ['q' => '_']))->json('groups'))->toBe([]);
});

it('caps each type and the length of the term', function () {
    MonitoredSystem::factory()->count(GlobalSearchService::MAX_PER_TYPE + 2)->sequence(fn ($s) => ['name' => "Shop branch {$s->index}"])->create();

    $groups = $this->actingAs($this->admin)->getJson(route('search', ['q' => 'shop']))->json('groups');

    expect($groups[0]['items'])->toHaveCount(GlobalSearchService::MAX_PER_TYPE);

    $this->actingAs($this->admin)->getJson(route('search', ['q' => str_repeat('a', GlobalSearchService::MAX_TERM_LENGTH + 1)]))
        ->assertUnprocessable();
});

it('is only for signed-in users', function () {
    $this->getJson(route('search', ['q' => 'shop']))->assertUnauthorized();
});
