<?php

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Create a test monitored system with beacon monitoring enabled
    $this->testServer = MonitoredSystem::factory()->create([
        'name' => 'Test Beacon Server',
        'url' => 'https://test.example.com',
        'is_active' => true,
        'enable_beaconx_monitoring' => true,
        'api_token' => 'test-beacon-token-123',
        'status' => 'Down', // Start as down
    ]);
});

it('accepts valid beacon data and creates health log', function () {
    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            'ram' => 67.8,
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(200)
        ->assertJson(['status' => 'signal_received']);

    // Verify health log was created
    expect(HealthLog::where('monitored_system_id', $this->testServer->id)->exists())->toBeTrue();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->first();
    expect($healthLog->cpu_usage)->toBe(45.5);
    expect($healthLog->ram_usage)->toBe(67.8);
    expect($healthLog->disk_usage)->toBe(23.4);
    expect($healthLog->status)->toBe('healthy');
    expect($healthLog->meta_data['failed_jobs'])->toBe(2);

    // Verify server status was updated
    $this->testServer->refresh();
    expect($this->testServer->status)->toBe('Up');
    expect($this->testServer->last_beacon_at)->not->toBeNull();
});

it('handles beacon data without optional cpu', function () {
    $beaconData = [
        'system' => [
            'ram' => 67.8,
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 0,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(200);

    // Verify CPU defaults to 0
    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->first();
    expect($healthLog->cpu_usage)->toBe(0.0);
});

it('handles beacon data without failed jobs', function () {
    $beaconData = [
        'system' => [
            'cpu' => 30.0,
            'ram' => 50.0,
            'disk' => 15.0,
        ],
        'workload' => [],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(200);

    // Verify failed_jobs defaults to 0
    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->first();
    expect($healthLog->meta_data['failed_jobs'])->toBe(0);
});

it('stores static agent facts in a snapshot and only metrics on the health log', function () {
    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
        'database' => ['driver' => 'mysql', 'connections_max' => 151, 'latency_ms' => 1.5, 'locks' => null],
        'cache' => ['driver' => 'redis', 'hits' => 5],
        'runtime' => ['php' => '8.4.1', 'laravel' => '13.0.0'],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->sole();

    expect($healthLog->meta_data)->not->toHaveKey('runtime')
        ->and($healthLog->meta_data['database'])->toBe(['latency_ms' => 1.5])
        ->and($healthLog->meta_data['cache'])->toBe(['hits' => 5])
        // The facts column is MySQL JSON, which reorders keys; compare pairs, not order.
        ->and($healthLog->agentSnapshot->facts)->toEqual([
            'cache' => ['driver' => 'redis'],
            'database' => ['connections_max' => 151, 'driver' => 'mysql'],
            'runtime' => ['laravel' => '13.0.0', 'php' => '8.4.1'],
        ]);
});

it('links repeated beacons with unchanged agent facts to one snapshot', function () {
    $beacon = ['system' => ['ram' => 20, 'disk' => 30], 'runtime' => ['php' => '8.4.1']];

    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();
    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    expect(HealthLog::where('monitored_system_id', $this->testServer->id)->distinct()->pluck('agent_snapshot_id'))
        ->toHaveCount(1)
        ->and($this->testServer->agentSnapshots()->count())->toBe(1);
});

it('keeps the reported BeaconX version as an agent fact', function () {
    $beacon = ['system' => ['ram' => 20, 'disk' => 30], 'meta' => ['beaconx_version' => 'v9.1.0']];

    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();
    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->latest('id')->first();

    expect($healthLog->agentSnapshot->facts['beaconx_version'])->toBe('v9.1.0')
        ->and($healthLog->meta_data)->not->toHaveKey('beaconx_version')
        ->and($this->testServer->agentSnapshots()->count())->toBe(1);
});

it('drops a malformed BeaconX version without rejecting the beacon', function (mixed $version) {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30],
        'meta' => ['beaconx_version' => $version],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->sole();

    expect($healthLog->agentSnapshot->facts)->not->toHaveKey('beaconx_version');
})->with([
    'array' => [['v9.1.0']],
    'number' => [9.1],
    'blank' => ['   '],
    'markup' => ['<b>v9</b>'],
    'too long' => [str_repeat('9', 51)],
]);

it('keeps the app environment and debug mode as agent facts', function () {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30],
        'meta' => ['environment' => 'production'],
        'security' => ['debug_mode' => true, 'maintenance_mode' => false],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->sole();

    expect($healthLog->agentSnapshot->facts['environment'])->toBe('production')
        ->and($healthLog->agentSnapshot->facts['security']['debug_mode'])->toBeTrue()
        ->and($healthLog->meta_data['security'])->toBe(['maintenance_mode' => false])
        ->and($healthLog->fullMetaData()['security'])->toEqual(['debug_mode' => true, 'maintenance_mode' => false]);
});

it('keeps the BeaconX 9.4 security settings once per system, not on every health log', function () {
    $security = [
        'ssl_expiry' => 864000,
        'maintenance_mode' => false,
        'php_config' => ['sapi' => 'cli', 'expose_php' => false, 'display_errors' => false, 'allow_url_include' => false, 'allow_url_fopen' => true, 'open_basedir' => false],
        'session_config' => ['driver' => 'database', 'secure' => true, 'http_only' => true, 'same_site' => 'lax', 'encrypt' => false, 'lifetime' => 120, 'expire_on_close' => false],
        'exposed_files' => ['env_mode' => '0640', 'env_world_readable' => false, 'public_files' => ['backup.sql']],
        'listening_ports' => [['address' => '0.0.0.0', 'port' => 443]],
        'ssh' => ['permit_root_login' => 'no', 'password_authentication' => false, 'port' => 22],
    ];

    foreach ([1, 2] as $beacon) {
        $this->postJson('/v1/report', ['system' => ['ram' => 20, 'disk' => 30], 'security' => $security], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();
    }

    $logs = HealthLog::where('monitored_system_id', $this->testServer->id)->get();
    $facts = $logs->first()->agentSnapshot->facts['security'];

    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('agent_snapshot_id')->unique())->toHaveCount(1)
        ->and(array_keys($facts))->toEqualCanonicalizing(['php_config', 'session_config', 'exposed_files', 'listening_ports', 'ssh'])
        ->and($facts['exposed_files']['public_files'])->toBe(['backup.sql'])
        ->and($logs->first()->meta_data['security'])->toBe(['ssl_expiry' => 864000, 'maintenance_mode' => false])
        ->and($logs->first()->fullMetaData()['security'])->toEqual($security);
});

it('drops an odd app environment without rejecting the beacon', function (mixed $environment) {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30],
        'meta' => ['environment' => $environment],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    expect(HealthLog::where('monitored_system_id', $this->testServer->id)->sole()->agentSnapshot->facts)->not->toHaveKey('environment');
})->with([
    'array' => [['production']],
    'blank' => [''],
    'spaces' => ['prod uction'],
    'too long' => [str_repeat('p', 51)],
]);

it('keeps the reported host size and server versions as agent facts', function () {
    $beacon = [
        'system' => ['ram' => 20, 'disk' => 30, 'cpu_cores' => 8, 'ram_total_mb' => 16384, 'disk_total_gb' => 157.43],
        'database' => ['driver' => 'mysql', 'server_version' => '10.6.28-MariaDB-log', 'latency_ms' => 1.2],
        'cache' => ['driver' => 'redis', 'server_version' => '7.2.5', 'hits' => 4],
        'runtime' => ['php' => '8.4.27', 'os_name' => 'AlmaLinux', 'os_version' => '8.10'],
    ];

    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();
    $this->postJson('/v1/report', $beacon, ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->latest('id')->first();
    $facts = $healthLog->agentSnapshot->facts;

    expect($facts['host'])->toEqual(['cpu_cores' => 8, 'ram_total_mb' => 16384, 'disk_total_gb' => 157.4])
        ->and($facts['database']['server_version'])->toBe('10.6.28-MariaDB-log')
        ->and($facts['cache']['server_version'])->toBe('7.2.5')
        ->and($facts['runtime']['os_name'])->toBe('AlmaLinux')
        ->and($healthLog->meta_data['database'])->toBe(['latency_ms' => 1.2])
        ->and($this->testServer->agentSnapshots()->count())->toBe(1);
});

it('drops an unusable host size without rejecting the beacon', function () {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30, 'cpu_cores' => '8', 'ram_total_mb' => -1, 'disk_total_gb' => 'big'],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->sole();

    expect($healthLog->agentSnapshot->facts)->not->toHaveKey('host');
});

it('keeps the reported OS updates and reboot as agent facts', function () {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30, 'updates' => [
            'reboot_required' => true, 'pending' => 12, 'security' => 5, 'checked_at' => '2026-12-11T06:00:00Z',
        ]],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $healthLog = HealthLog::where('monitored_system_id', $this->testServer->id)->sole();

    expect($healthLog->agentSnapshot->facts['os_updates'])->toEqual([
        'reboot_required' => true, 'pending' => 12, 'security' => 5, 'checked_at' => '2026-12-11T06:00:00Z',
    ])->and($healthLog->meta_data)->not->toHaveKey('os_updates');
});

it('drops unusable OS update values without rejecting the beacon', function (mixed $updates, ?array $expected) {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30, 'updates' => $updates],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $facts = HealthLog::where('monitored_system_id', $this->testServer->id)->sole()->agentSnapshot->facts;

    expect($facts['os_updates'] ?? null)->toEqual($expected);
})->with([
    'nothing known' => [['reboot_required' => null, 'pending' => null, 'security' => null, 'checked_at' => null], null],
    'odd values' => [
        ['reboot_required' => 'yes', 'pending' => -1, 'security' => '5', 'checked_at' => 'yesterday'],
        null,
    ],
    'some usable' => [
        ['reboot_required' => false, 'pending' => 1000000, 'security' => 2],
        // Null facts are not stored (HealthLogPayloadSplitter)
        ['reboot_required' => false, 'security' => 2],
    ],
    'not a section' => ['none', null],
]);

it('validates required ram field', function () {
    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            // Missing 'ram'
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'message' => 'Invalid data format',
            'errors' => [
                'system.ram' => ['The system.ram field is required.'],
            ],
        ]);
});

it('validates required disk field', function () {
    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            'ram' => 67.8,
            // Missing 'disk'
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'message' => 'Invalid data format',
            'errors' => [
                'system.disk' => ['The system.disk field is required.'],
            ],
        ]);
});

it('validates numeric ranges', function () {
    $beaconData = [
        'system' => [
            'cpu' => 150.0, // Invalid: > 100
            'ram' => -5.0,  // Invalid: < 0
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => -1, // Invalid: < 0
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(422)
        ->assertJson([
            'message' => 'Invalid data format',
        ]);

    $errors = $response->json('errors');
    expect($errors)->toHaveKey('system.cpu');
    expect($errors)->toHaveKey('system.ram');
    expect($errors)->toHaveKey('workload.failed_jobs');
});

it('rejects requests without beacon token', function () {
    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            'ram' => 67.8,
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData);

    $response->assertStatus(401)
        ->assertJson(['message' => 'Beacon not recognized']);
});

it('rejects requests with invalid beacon token', function () {
    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            'ram' => 67.8,
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'invalid-token',
    ]);

    $response->assertStatus(401)
        ->assertJson(['message' => 'Beacon not recognized']);
});

it('rejects requests for servers without beacon monitoring enabled', function () {
    // Disable beacon monitoring for the test server
    $this->testServer->update(['enable_beaconx_monitoring' => false]);

    $beaconData = [
        'system' => [
            'cpu' => 45.5,
            'ram' => 67.8,
            'disk' => 23.4,
        ],
        'workload' => [
            'failed_jobs' => 2,
        ],
    ];

    $response = $this->postJson('/v1/report', $beaconData, [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ]);

    $response->assertStatus(401)
        ->assertJson(['message' => 'Beacon not recognized']);
});

it('records a validation failure as an already-resolved event', function () {
    $this->postJson('/v1/report', ['system' => ['cpu' => 10]], [
        'X-Beacon-Token' => 'test-beacon-token-123',
    ])->assertStatus(422);

    $event = MonitoredSystemBeaconError::where('monitored_system_id', $this->testServer->id)->sole();

    expect($event->type)->toBe('validation_failure')
        ->and($event->resolved_at)->not->toBeNull();
});

it('marks the system up and keeps the agent response time out of HTTP latency', function () {
    $this->testServer->update(['is_online' => false, 'response_times' => [300]]);

    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
        'performance' => ['avg_response_time' => 125],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    $fresh = $this->testServer->fresh();

    expect($fresh->is_online)->toBeTrue()
        ->and($fresh->status)->toBe('Up')
        ->and($fresh->last_beacon_at)->not->toBeNull()
        ->and($fresh->response_times)->toBe([300])
        ->and($fresh->healthLogs()->sole()->meta_data['avg_response_time'])->toBe(125);
});

it('handles beacons statelessly without starting a session', function () {
    $response = $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
    ], ['X-Beacon-Token' => 'test-beacon-token-123']);

    $response->assertOk()
        ->assertCookieMissing(config('session.cookie'))
        ->assertCookieMissing('XSRF-TOKEN');
});

it('rate limits beacon reports per token', function () {
    $payload = ['system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30]];
    $headers = ['X-Beacon-Token' => 'test-beacon-token-123'];

    for ($i = 0; $i < 60; $i++) {
        $this->postJson('/v1/report', $payload, $headers)->assertOk();
    }

    $this->postJson('/v1/report', $payload, $headers)->assertStatus(429);
});

it('closes an open silence even when the system was never marked offline', function () {
    // e.g. a maintenance window suppressing status flips kept is_online true.
    $this->testServer->update(['is_online' => true, 'status' => 'Up']);
    $silence = MonitoredSystemBeaconError::factory()->silence(3)->create([
        'monitored_system_id' => $this->testServer->id,
        'occurred_at' => now()->subMinutes(20),
    ]);

    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    expect($silence->fresh()->resolved_at)->not->toBeNull();
});

it('acknowledges but ignores beacons from an inactive system', function () {
    $this->testServer->update(['is_active' => false, 'is_online' => false, 'status' => 'Down']);

    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])
        ->assertOk()
        ->assertJson(['status' => 'signal_received']);

    expect(HealthLog::where('monitored_system_id', $this->testServer->id)->count())->toBe(0)
        ->and($this->testServer->fresh()->is_online)->toBeFalse();
});

it('records the npm packages a BeaconX 9.4 agent reports', function () {
    $this->postJson('/v1/report', [
        'system' => ['ram' => 20, 'disk' => 30],
        'npm' => ['content_hash' => str_repeat('cd', 32), 'packages' => [['name' => 'axios', 'version' => '1.7.9'], ['name' => 'bad name', 'version' => '1.0.0']]],
    ], ['X-Beacon-Token' => 'test-beacon-token-123'])->assertOk();

    expect($this->testServer->npmPackages()->pluck('version', 'name')->all())->toBe(['axios' => '1.7.9'])
        ->and($this->testServer->fresh()->npm_content_hash)->toBe(str_repeat('cd', 32));
});
