<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Models\User;

/**
 * Changes a Resolv ticket on behalf of a WatchTowerX user: Resolv acts as the
 * staff member with the user's email, so its history and notifications name
 * them. Resolv's refusals become messages a person can act on.
 */
class ResolvTicketActionService
{
    /** Closing emails the requester, so it is left to Resolv itself. */
    public const STATUSES = ['open', 'pending', 'resolved'];

    private const HTTP_OK = 200;

    private const HTTP_FORBIDDEN = 403;

    private const HTTP_NOT_FOUND = 404;

    private const HTTP_METHOD_NOT_ALLOWED = 405;

    private const HTTP_UNPROCESSABLE = 422;

    private const HTTP_BAD_GATEWAY = 502;

    /** Resolv's 403 for an acting_as that is not staff, as opposed to a key without the scope. */
    private const ACTING_AS_REFUSED = 'acting_as';

    public function __construct(
        private readonly ResolvClient $resolv,
        private readonly OpsBoardService $board,
    ) {}

    /**
     * @param  array{status?: string, priority?: string, assign?: bool}  $changes
     * @return array{ok: bool, status: int, ticket: ?array<string, mixed>, message: ?string}
     */
    public function update(User $user, string $reference, array $changes): array
    {
        $payload = ['acting_as' => $user->email]
            + array_intersect_key($changes, array_flip(['status', 'priority']));

        if (array_key_exists('assign', $changes)) {
            $payload['assignee'] = $changes['assign'] ? $user->email : null;
        }

        $response = $this->resolv->updateTicket($reference, $payload);

        if ($response->ok) {
            $this->board->forgetFreshTickets();
            $ticket = $response->data();

            return ['ok' => true, 'status' => self::HTTP_OK, 'ticket' => is_array($ticket) ? $ticket : null, 'message' => null];
        }

        [$status, $message] = $this->refusal($response, $user);

        return ['ok' => false, 'status' => $status, 'ticket' => null, 'message' => $message];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function refusal(ResolvResponse $response, User $user): array
    {
        return match (true) {
            $response->status === self::HTTP_FORBIDDEN && str_starts_with((string) $response->error, self::ACTING_AS_REFUSED) => [
                self::HTTP_FORBIDDEN,
                "No Resolv admin or agent who may update tickets has your email ({$user->email}).",
            ],
            $response->status === self::HTTP_FORBIDDEN => [
                self::HTTP_BAD_GATEWAY,
                "WatchTowerX's Resolv key can't change tickets: give it the tickets:manage scope in Resolv.",
            ],
            $response->status === self::HTTP_METHOD_NOT_ALLOWED => [
                self::HTTP_BAD_GATEWAY,
                "This Resolv can't change tickets from WatchTowerX yet: it needs updating.",
            ],
            $response->status === self::HTTP_NOT_FOUND => [self::HTTP_NOT_FOUND, 'Resolv has no ticket with that reference.'],
            $response->status === self::HTTP_UNPROCESSABLE => [self::HTTP_UNPROCESSABLE, $response->error ?? 'Resolv refused the change.'],
            default => [self::HTTP_BAD_GATEWAY, $response->error ?? 'Resolv could not be reached.'],
        };
    }
}
