<?php

declare(strict_types=1);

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
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->feedbackItem = [
        'reference_id' => 'TKT-00398',
        'subject' => 'Invoice PDF missing',
        'status' => 'closed',
        'rating' => 2,
        'comment' => 'Took three days.',
        'submitted_at' => '2026-12-04T16:20:11+02:00',
        'application' => ['slug' => 'payments-api', 'name' => 'Payments API'],
        'customer' => ['id' => 7, 'name' => 'Acme Ltd'],
        'url' => 'https://resolv.example/tickets/398',
    ];
    $this->board = [
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ];
});

it('loads the latest feedback after the board, ten at most', function () {
    Http::fake([...$this->board, 'resolv.example/api/v1/feedback*' => Http::response(['data' => [$this->feedbackItem]])]);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('feedback')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('feedback.items.0.reference_id', 'TKT-00398')
                ->where('feedback.items.0.rating', 2)
                ->where('feedback.error', null)));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/v1/feedback')
        && (int) $request['per_page'] === 10 && ! isset($request['application']));
});

it('follows the board application filter', function () {
    Http::fake([...$this->board, 'resolv.example/api/v1/feedback*' => Http::response(['data' => []])]);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['application' => 'payments-api']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('feedback.items', [])));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/v1/feedback')
        && $request['application'] === 'payments-api');
});

it('shows why when the key lacks the feedback scope, and keeps the board', function () {
    Http::fake([
        ...$this->board,
        'resolv.example/api/v1/feedback*' => Http::response(['message' => 'This key does not have the feedback:read scope.'], 403),
    ]);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.unreachable_since', null)
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('feedback.items', [])
                ->where('feedback.error', 'This key does not have the feedback:read scope.')));
});

it('treats an application Resolv does not know as no feedback', function () {
    Http::fake([...$this->board, 'resolv.example/api/v1/feedback*' => Http::response(['message' => 'The selected application is invalid.'], 422)]);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['application' => 'not-in-resolv']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('feedback.items', [])
            ->where('feedback.error', null)));
});

it('keeps the last feedback while Resolv is unreachable', function () {
    Http::fake([...$this->board, 'resolv.example/api/v1/feedback*' => Http::response(['data' => [$this->feedbackItem]])]);
    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->has('feedback.items', 1)));

    $this->travel(31)->seconds();
    Http::fake(fn () => throw new ConnectionException('timed out'));

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('feedback.items.0.reference_id', 'TKT-00398')
            ->where('feedback.error', 'Resolv could not be reached.')));
});

it('calls nothing for feedback while the integration is off', function () {
    Http::fake();
    ConfigService::set('resolv_integration', false);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('feedback.items', [])));

    Http::assertNothingSent();
});
