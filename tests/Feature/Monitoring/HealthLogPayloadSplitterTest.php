<?php

declare(strict_types=1);

use App\Services\MonitoredSystemServices\HealthLogPayloadSplitter;

beforeEach(function () {
    $this->splitter = new HealthLogPayloadSplitter;
});

dataset('payloads', fn () => array_map(
    fn (array $payload) => [$payload],
    require __DIR__.'/../../Fixtures/health_payloads.php',
));

it('round-trips every payload losslessly', function (array $payload) {
    [$metrics, $facts] = $this->splitter->split($payload);

    expect($this->splitter->normalize($this->splitter->merge($metrics, $facts)))
        ->toBe($this->splitter->normalize($payload));
})->with('payloads');

it('round-trips through JSON storage', function (array $payload) {
    // Health logs have always been stored through the JSON cast, so the
    // original to reproduce is the payload as stored, not as sent.
    $original = json_decode(json_encode($payload), true);

    [$metrics, $facts] = $this->splitter->split($original);

    $stored = json_decode(json_encode($metrics), true);
    $snapshot = json_decode(json_encode($facts), true);

    expect($this->splitter->normalize($this->splitter->merge($stored, $snapshot)))
        ->toBe($this->splitter->normalize($original));
})->with('payloads');

it('moves the static agent facts out of the metrics', function () {
    $payload = (require __DIR__.'/../../Fixtures/health_payloads.php')['mysql agent'];

    [$metrics, $facts] = $this->splitter->split($payload);

    expect($facts)->toBe([
        'runtime' => ['php' => '8.4.1', 'laravel' => '12.62.0'],
        'security' => ['file_permissions' => ['.env' => ['exists' => true, 'writable' => false, 'readable' => true]]],
        'cache' => ['driver' => 'redis'],
        'database' => ['driver' => 'mysql', 'connections_max' => 151],
    ]);
    expect($metrics)->not->toHaveKey('runtime')
        ->and($metrics['security'])->toBe([])
        ->and($metrics['cache'])->toBe(['hits' => 1200, 'misses' => 31])
        ->and($metrics['database'])->not->toHaveKeys(['driver', 'connections_max'])
        ->and($metrics['database']['latency_ms'])->toBe(1.2);
});

it('keeps dynamic values such as ssl expiry and largest tables in the metrics', function () {
    $payload = (require __DIR__.'/../../Fixtures/health_payloads.php')['mssql agent'];

    [$metrics] = $this->splitter->split($payload);

    expect($metrics['security']['ssl_expiry'])->toBe(20835943)
        ->and($metrics['database']['largest_tables'])->toBe($payload['database']['largest_tables'])
        ->and($metrics['timestamp'])->toBe('2026-08-26T07:42:25.839707Z');
});

it('drops null-valued keys but keeps nulls inside lists', function () {
    [$metrics] = $this->splitter->split([
        'database' => ['locks' => null, 'latency_ms' => 1.0],
        'performance' => ['samples' => [1, null, 3]],
        'indexes' => [['table' => 't', 'index' => null]],
    ]);

    expect($metrics)->toBe([
        'database' => ['latency_ms' => 1.0],
        'performance' => ['samples' => [1, null, 3]],
        'indexes' => [['table' => 't']],
    ]);
});

it('records only the static facts the agent actually sent', function () {
    $payload = (require __DIR__.'/../../Fixtures/health_payloads.php')['minimal agent'];

    [$metrics, $facts] = $this->splitter->split($payload);

    expect($facts)->toBe([])->and($metrics)->toBe($payload);
});

it('treats a null static fact as absent', function () {
    [, $facts] = $this->splitter->split(['database' => ['driver' => 'mysql', 'connections_max' => null]]);

    expect($facts)->toBe(['database' => ['driver' => 'mysql']]);
});

it('leaves a list where a static path expects an object untouched', function () {
    [$metrics, $facts] = $this->splitter->split(['database' => ['mysql', 151], 'runtime' => []]);

    expect($facts)->toBe(['runtime' => []])
        ->and($metrics)->toBe(['database' => ['mysql', 151]]);
});

it('is idempotent when splitting an already split payload', function (array $payload) {
    [$metrics, $facts] = $this->splitter->split($payload);
    [$again, $againFacts] = $this->splitter->split($this->splitter->merge($metrics, $facts));

    expect($again)->toBe($metrics)
        ->and($this->splitter->normalize($againFacts))->toBe($this->splitter->normalize($facts));
})->with('payloads');

it('hashes facts independently of key order and null keys', function () {
    $a = ['runtime' => ['php' => '8.4.1', 'laravel' => '12.0'], 'cache' => ['driver' => 'redis']];
    $b = ['cache' => ['driver' => 'redis', 'size' => null], 'runtime' => ['laravel' => '12.0', 'php' => '8.4.1']];

    expect($this->splitter->hash($a))->toBe($this->splitter->hash($b))
        ->toHaveLength(64);
});

it('hashes different facts differently', function () {
    expect($this->splitter->hash(['runtime' => ['php' => '8.4.1']]))
        ->not->toBe($this->splitter->hash(['runtime' => ['php' => '8.4.2']]));
});

it('hashes an empty fact set consistently', function () {
    expect($this->splitter->hash([]))->toBe(hash('sha256', '[]'));
});
