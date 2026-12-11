<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    $this->server = MonitoredSystem::factory()->create([
        'is_active' => true,
        'enable_beaconx_monitoring' => true,
        'api_token' => 'test-beacon-token-123',
    ]);

    $this->report = fn (array $extra = []) => $this->postJson('/v1/report', array_merge([
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
    ], $extra), ['X-Beacon-Token' => 'test-beacon-token-123']);
});

it('records the packages in a report', function () {
    ($this->report)(['composer' => [
        'content_hash' => '0123456789abcdef0123456789abcdef',
        'packages' => [['name' => 'laravel/framework', 'version' => 'v13.1.0']],
    ]])->assertOk();

    expect($this->server->packages()->installed()->pluck('version', 'name')->all())
        ->toBe(['laravel/framework' => 'v13.1.0']);
});

it('accepts a report from an agent without packages', function () {
    ($this->report)()->assertOk();

    expect($this->server->packages()->count())->toBe(0);
});

it('accepts a report with a malformed composer section', function () {
    ($this->report)(['composer' => ['packages' => 'everything']])->assertOk();

    expect($this->server->packages()->count())->toBe(0);
});
