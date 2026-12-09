<?php

declare(strict_types=1);

use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use App\Models\EnvironmentAlertPolicy;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);
});

it('opens the board in TV mode with tv=1', function () {
    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('OpsBoard/Index')->where('tv', true));
});

it('opens the normal board without tv or with tv=0', function () {
    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('tv', false));

    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 0]))
        ->assertInertia(fn (Assert $page) => $page->where('tv', false));
});

it('does not pass tv to Resolv as a ticket filter', function () {
    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertInertia(fn (Assert $page) => $page->missing('board.filters.tv'));

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'tv='));
});

it('refuses a tv value that is not a yes or no', function () {
    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 'kiosk']))
        ->assertSessionHasErrors('tv');
});

it('keeps TV mode behind the Ops Board permission', function () {
    $viewer = User::factory()->create();

    $this->actingAs($viewer)->get(route('ops-board.index', ['tv' => 1]))->assertForbidden();
});

it('sends the sound switch with each reload, so a TV left open sees it change', function () {
    ConfigService::set('ops_board_sounds', false);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly(
            ['board', 'github', 'feedback', 'stats', 'timeline', 'appConfig'],
            fn (Assert $reload) => $reload->where('appConfig.ops_board_sounds', false),
        ));
});

it('gives the TV each event sound as Settings has it, with each reload', function () {
    $sound = AlertSound::factory()->create();
    AlertSoundEvent::query()->where('event_key', 'outage')->update(['alert_sound_id' => $sound->id, 'volume' => 70]);
    AlertSoundEvent::query()->where('event_key', 'merge')->update(['is_enabled' => false]);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sounds.outage', ['enabled' => true, 'volume' => 70, 'url' => route('alert-sounds.file', $sound)])
            ->where('sounds.merge.enabled', false)
            ->where('sounds.deploy', ['enabled' => true, 'volume' => 100, 'url' => null])
            ->reloadOnly(
                ['board', 'github', 'feedback', 'stats', 'timeline', 'appConfig', 'sounds'],
                fn (Assert $reload) => $reload->has('sounds', count(AlertSoundEvent::KEYS)),
            ));
});

it('gives the TV the built-in tone while the chosen sound is deleted', function () {
    $sound = AlertSound::factory()->create();
    AlertSoundEvent::query()->where('event_key', 'outage')->update(['alert_sound_id' => $sound->id]);
    $sound->delete();

    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('sounds.outage.url', null));
});

it('tells the TV which environments stay quiet, as their policy has it', function () {
    EnvironmentAlertPolicy::updateOrCreate(['environment' => 'Development'], ['telegram' => false, 'email' => true, 'sound' => true]);
    AlertPolicy::clearCache();

    $this->actingAs($this->admin)->get(route('ops-board.index', ['tv' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('quietEnvironments', ['Staging'])
            ->reloadOnly(['quietEnvironments'], fn (Assert $reload) => $reload->where('quietEnvironments', ['Staging'])));

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('quietEnvironments', []));
});

it('sends no sounds to the board outside TV mode', function () {
    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('sounds', null));
});
