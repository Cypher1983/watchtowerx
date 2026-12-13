<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create(['email' => 'jane@example.com']))->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->updated = [
        'reference_id' => 'TKT-00412',
        'subject' => 'Payments API not responding',
        'status' => 'pending',
        'priority' => 'high',
        'assignee' => ['name' => 'Jane'],
    ];
});

it('sends the change to Resolv as the signed-in user and returns the ticket', function () {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => $this->updated])]);

    $this->actingAs($this->admin)
        ->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['status' => 'pending', 'priority' => 'high', 'assignee' => 'me'])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.assignee.name', 'Jane');

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && $request->url() === 'https://resolv.example/api/v1/tickets/TKT-00412'
        && $request->hasHeader('Authorization', 'Bearer rsv_SECRET')
        && $request->data() === [
            'acting_as' => 'jane@example.com',
            'status' => 'pending',
            'priority' => 'high',
            'assignee' => 'jane@example.com',
        ]);
});

it('reads Resolv afresh for the board after a change, but not after a refusal', function () {
    $listed = 0;
    Http::fake([
        'resolv.example/api/v1/tickets?*' => function () use (&$listed) {
            $listed++;

            return Http::response(['data' => [$this->updated], 'meta' => ['total' => 1]]);
        },
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
        'resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => $this->updated]),
        'resolv.example/api/v1/tickets/TKT-404' => Http::response(['message' => 'Not found.'], 404),
    ]);

    $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
    expect($listed)->toBe(1);

    $this->actingAs($this->admin)->patchJson(route('ops-board.ticket.update', 'TKT-404'), ['status' => 'pending'])->assertNotFound();
    $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
    expect($listed)->toBe(1);

    $this->actingAs($this->admin)->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['status' => 'pending'])->assertOk();
    $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
    expect($listed)->toBe(2);
});

it('unassigns with a null assignee', function () {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => [...$this->updated, 'assignee' => null]])]);

    $this->actingAs($this->admin)
        ->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['assignee' => null])
        ->assertOk();

    Http::assertSent(fn (Request $request) => $request->data() === ['acting_as' => 'jane@example.com', 'assignee' => null]);
});

it('never lets the browser name someone else', function () {
    Http::fake();

    $this->actingAs($this->admin)
        ->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['assignee' => 'someone@example.com', 'acting_as' => 'boss@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assignee');

    Http::assertNothingSent();
});

it('refuses closing, unknown priorities and an empty change', function (array $changes, string $field) {
    Http::fake();

    $this->actingAs($this->admin)
        ->patchJson(route('ops-board.ticket.update', 'TKT-00412'), $changes)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    Http::assertNothingSent();
})->with([
    'closed' => [['status' => 'closed'], 'status'],
    'unknown priority' => [['priority' => 'whenever'], 'priority'],
    'nothing' => [[], 'status'],
]);

it('is admin-only until an admin grants the permission to a role', function () {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => $this->updated])]);
    $manager = tap(User::factory()->create())->assignRole('manager');
    Role::findByName('manager')->givePermissionTo(Permission::ViewOpsBoard->value);

    $this->actingAs($manager)->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['status' => 'pending'])->assertForbidden();
    $this->actingAs($manager)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.manageResolvTickets', false));
    Http::assertNothingSent();

    Role::findByName('manager')->givePermissionTo(Permission::ManageResolvTickets->value);

    $this->actingAs($manager->fresh())->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['status' => 'pending'])->assertOk();
});

it('lets those who may change tickets read one without the Ops Board', function () {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => $this->updated])]);
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->getJson(route('ops-board.ticket', 'TKT-00412'))->assertForbidden();

    Role::findByName('manager')->givePermissionTo(Permission::ManageResolvTickets->value);

    $this->actingAs($manager->fresh())->get(route('ops-board.index'))->assertForbidden();
    $this->actingAs($manager->fresh())->getJson(route('ops-board.ticket', 'TKT-00412'))
        ->assertOk()
        ->assertJsonPath('data.assignee.name', 'Jane');
});

it('turns Resolv refusals into messages a person can act on', function (mixed $resolv, int $status, string $message) {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => $resolv]);

    $this->actingAs($this->admin)
        ->patchJson(route('ops-board.ticket.update', 'TKT-00412'), ['status' => 'pending'])
        ->assertStatus($status)
        ->assertJson(['message' => $message]);
})->with([
    'not a Resolv agent' => [
        fn () => Http::response(['message' => 'acting_as must be a Resolv admin or agent who may update tickets.'], 403),
        403,
        'No Resolv admin or agent who may update tickets has your email (jane@example.com).',
    ],
    'key without the scope' => [
        fn () => Http::response(['message' => 'This key does not have the tickets:manage scope.'], 403),
        502,
        "WatchTowerX's Resolv key can't change tickets: give it the tickets:manage scope in Resolv.",
    ],
    'Resolv too old' => [
        fn () => Http::response(['message' => 'The PATCH method is not supported for route api/v1/tickets/TKT-00412.'], 405),
        502,
        "This Resolv can't change tickets from WatchTowerX yet: it needs updating.",
    ],
    'unknown ticket' => [fn () => Http::response(['message' => 'Not found.'], 404), 404, 'Resolv has no ticket with that reference.'],
    'invalid change' => [fn () => Http::response(['message' => 'The selected priority is invalid.'], 422), 422, 'The selected priority is invalid.'],
    'unreachable' => [fn () => fn () => throw new ConnectionException('timed out'), 502, 'Resolv could not be reached.'],
]);
