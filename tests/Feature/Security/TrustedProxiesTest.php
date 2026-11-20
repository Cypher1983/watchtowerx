<?php

declare(strict_types=1);

it('trusts forwarded headers from any client by default', function () {
    $this->get('/login', ['X-Forwarded-For' => '203.0.113.9'])->assertOk();

    expect(request()->ip())->toBe('203.0.113.9');
});

it('ignores forwarded headers from clients that are not configured proxies', function () {
    config(['app.trusted_proxies' => '10.0.0.1, 10.0.0.2']);

    $this->get('/login', ['X-Forwarded-For' => '203.0.113.9'])->assertOk();

    expect(request()->ip())->toBe('127.0.0.1');
});
