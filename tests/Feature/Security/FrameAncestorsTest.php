<?php

declare(strict_types=1);

it('only lets the app frame itself when no embedding origins are configured', function () {
    config(['cors.allowed_origins' => []]);

    $this->get('/login')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
});

it('lets the configured origins embed the app', function () {
    config(['cors.allowed_origins' => ['https://cloud.example.com', ' https://intranet.example.com']]);

    $this->get('/login')->assertHeader(
        'Content-Security-Policy',
        "frame-ancestors 'self' https://cloud.example.com https://intranet.example.com",
    );
});
