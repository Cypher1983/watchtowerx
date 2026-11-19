<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as BaseVerifier;

/**
 * Standard CSRF verification with no exceptions. Do not skip it based on the
 * Referer / Origin headers (attacker-controlled) or for named routes: the session
 * cookie is SameSite=none for iframe embedding, so the token is the only defence.
 * Pages rendered inside the embedding iframe carry the token like any other page.
 */
class VerifyCsrfToken extends BaseVerifier
{
}
