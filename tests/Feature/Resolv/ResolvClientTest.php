<?php

declare(strict_types=1);

use App\Services\Resolv\ResolvClient;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    $this->client = app(ResolvClient::class);
});

it('lists tickets with the filters and the integration key', function () {
    Http::fake(['resolv.example/api/v1/tickets*' => Http::response([
        'data' => [['reference_id' => 'TKT-00412', 'priority' => 'urgent']],
        'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1, 'last_page' => 1],
    ])]);

    $response = $this->client->tickets(['status' => 'open,pending', 'application' => 'payments-api']);

    expect($response->ok)->toBeTrue()
        ->and($response->data())->toBe([['reference_id' => 'TKT-00412', 'priority' => 'urgent']])
        ->and($response->body['meta']['total'])->toBe(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && $request->url() === 'https://resolv.example/api/v1/tickets?status=open%2Cpending&application=payments-api'
        && $request->hasHeader('Authorization', 'Bearer rsv_SECRET')
        && $request->hasHeader('Accept', 'application/json'));
});

it('reads one ticket and the application summary', function () {
    Http::fake([
        'resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => ['reference_id' => 'TKT-00412', 'thread' => []]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => [['slug' => 'payments-api', 'open' => 3]]]),
    ]);

    expect($this->client->ticket('TKT-00412')->data()['reference_id'])->toBe('TKT-00412')
        ->and($this->client->applicationsSummary()->data()[0]['open'])->toBe(3);
});

it('opens a ticket and posts an event as JSON', function () {
    Http::fake([
        'resolv.example/api/v1/tickets' => Http::response(['reference_id' => 'TKT-00412', 'url' => 'https://resolv.example/tickets/412'], 201),
        'resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['created_at' => '2026-12-03T09:51:40+02:00'], 201),
    ]);

    $opened = $this->client->openTicket(['application' => 'payments-api', 'source' => 'watchtowerx', 'external_ref' => 'wtx-outage-1']);
    $event = $this->client->postEvent('TKT-00412', ['type' => 'recovered', 'external_ref' => 'wtx-outage-1']);

    expect($opened->ok)->toBeTrue()->and($opened->status)->toBe(201)
        ->and($opened->body['reference_id'])->toBe('TKT-00412')
        ->and($event->ok)->toBeTrue();
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://resolv.example/api/v1/tickets'
        && $request['external_ref'] === 'wtx-outage-1');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://resolv.example/api/v1/tickets/TKT-00412/events'
        && $request['type'] === 'recovered');
});

it('returns Resolv\'s message when it refuses a call, and logs it', function () {
    Log::spy();
    Http::fake(['*' => Http::response(['message' => 'This key lacks the tickets:write scope.'], 403)]);

    $response = $this->client->openTicket(['application' => 'payments-api']);

    expect($response->ok)->toBeFalse()
        ->and($response->status)->toBe(403)
        ->and($response->error)->toBe('This key lacks the tickets:write scope.');
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Resolv request was refused'
        && $context['status'] === 403)->once();
});

it('does not throw when Resolv cannot be reached, and keeps the key out of the log', function () {
    Log::spy();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

    $response = $this->client->tickets();

    expect($response->ok)->toBeFalse()
        ->and($response->status)->toBeNull()
        ->and($response->error)->toBe('Resolv could not be reached.');
    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Resolv request failed')->once();
    Log::shouldNotHaveReceived('error', [Mockery::on(fn ($message) => str_contains((string) $message, 'SECRET'))]);
});

it('makes no call while the integration is off or not configured', function (string $key, mixed $value) {
    Http::fake();
    ConfigService::set($key, $value);

    $response = app(ResolvClient::class)->tickets();

    expect($response->ok)->toBeFalse()
        ->and($this->client->isEnabled())->toBeFalse();
    Http::assertNothingSent();
})->with([
    'switched off' => ['resolv_integration', false],
    'no URL' => ['resolv_base_url', null],
    'no key' => ['resolv_api_key', null],
]);
