<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

/** The framework CSRF middleware the web group runs, minus its blanket "skip CSRF while running tests". */
function csrfMiddleware(): VerifyCsrfToken
{
    return new class(app(), app('encrypter')) extends VerifyCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
}

function postWithoutToken(array $headers): Request
{
    $request = Request::create('/settings/toggle-email', 'POST');
    $request->headers->add($headers);
    $request->setLaravelSession(app('session.store'));

    return $request;
}

it('rejects a tokenless post even when Referer / Origin name an embedding origin', function (array $headers) {
    config(['cors.allowed_origins' => ['syncix.consulteaze.com', 'https://syncix.consulteaze.com']]);

    csrfMiddleware()->handle(postWithoutToken($headers), fn () => response('passed'));
})->with([
    'referer' => [['Referer' => 'https://syncix.consulteaze.com/apps/watchtowerx']],
    'origin' => [['Origin' => 'https://syncix.consulteaze.com']],
])->throws(TokenMismatchException::class);

it('accepts a post carrying the session token', function () {
    $request = postWithoutToken([]);
    $request->session()->regenerateToken();
    $request->headers->set('X-CSRF-TOKEN', $request->session()->token());

    $response = csrfMiddleware()->handle($request, fn () => response('passed'));

    expect($response->getContent())->toBe('passed');
});
