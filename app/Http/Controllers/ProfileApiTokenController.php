<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Auth\ApiTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The signed-in person's own API tokens, from their profile. The new token's
 * secret is flashed once and shown once; it is never stored in readable form.
 */
class ProfileApiTokenController extends Controller
{
    private const NAME_MAX = 100;

    public function __construct(
        private readonly ApiTokenService $tokens,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:'.self::NAME_MAX],
            // The profile only makes scoped tokens; a full-access one stays an API call away.
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(array_keys(ApiTokenService::ABILITIES))],
            'expires_in_days' => ['nullable', 'integer', Rule::in(ApiTokenService::EXPIRY_DAYS)],
        ]);

        $token = $this->tokens->create(
            $request->user(),
            $validated['name'],
            $validated['abilities'],
            isset($validated['expires_in_days']) ? (int) $validated['expires_in_days'] : null,
        );

        return back()
            ->with('success', 'API token created. Copy it now: it is shown only once.')
            ->with('newPersonalApiToken', $token->plainTextToken);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        if (! $this->tokens->revoke($request->user(), $token)) {
            return back()->with('error', 'That token no longer exists.');
        }

        return back()->with('success', 'API token revoked.');
    }
}
