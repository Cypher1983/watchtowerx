<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Http\Controllers\Api\MaintenanceWindowController;
use App\Http\Controllers\Api\SystemStatusController;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A person's API tokens: the abilities a token may carry, the list shown on
 * the profile, and creating and revoking them. Every create and revoke is
 * recorded in the audit log; the token itself never is.
 */
class ApiTokenService
{
    /** Every ability a token may be given, with what it lets the caller do. */
    public const ABILITIES = [
        SystemStatusController::ABILITY => 'Read the up/down state of the systems you may view (Resolv)',
        MaintenanceWindowController::ABILITY => 'Start and end maintenance windows on systems you may update (deploy pipelines)',
    ];

    /** The lifetimes offered on the profile, in days. */
    public const EXPIRY_DAYS = [30, 90, 365];

    /** A token made without abilities can do everything its owner can over the API. */
    public const FULL_ACCESS = '*';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The user's tokens, newest first, without their secrets.
     *
     * @return list<array{id: int, name: string, abilities: list<string>, full_access: bool, last_used_at: ?string, expires_at: ?string, expired: bool, created_at: ?string}>
     */
    public function listFor(User $user): array
    {
        return $user->tokens()
            ->orderByDesc('id')
            ->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'id' => (int) $token->getKey(),
                'name' => (string) $token->name,
                'abilities' => array_values((array) $token->abilities),
                'full_access' => in_array(self::FULL_ACCESS, (array) $token->abilities, true),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'expired' => $token->expires_at !== null && $token->expires_at->isPast(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $abilities  empty for a full-access token
     */
    public function create(User $user, string $name, array $abilities, ?int $expiresInDays = null): NewAccessToken
    {
        $abilities = $abilities === [] ? [self::FULL_ACCESS] : array_values(array_unique($abilities));
        $expiresAt = $expiresInDays === null ? null : now()->addDays($expiresInDays);

        $token = $user->createToken($name, $abilities, $expiresAt);

        $this->audit->record($token->accessToken, 'created', [
            'name' => ['old' => null, 'new' => $name],
            'abilities' => ['old' => null, 'new' => implode(', ', $abilities)],
            'expires_at' => ['old' => null, 'new' => $expiresAt?->toDateTimeString()],
        ]);

        return $token;
    }

    /** Revokes one of the user's own tokens; false when they have no such token. */
    public function revoke(User $user, int $tokenId): bool
    {
        $token = $user->tokens()->whereKey($tokenId)->first();

        if (! $token instanceof PersonalAccessToken) {
            return false;
        }

        $this->audit->record($token, 'deleted', [
            'name' => ['old' => $token->name, 'new' => null],
        ]);

        return (bool) $token->delete();
    }
}
