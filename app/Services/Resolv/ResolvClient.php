<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Services\SystemServices\ConfigService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Calls Resolv's integration API with the admin-configured URL and key. Every
 * call returns a ResolvResponse; none throws.
 */
class ResolvClient
{
    private const READ_TIMEOUT_SECONDS = 5;

    private const WRITE_TIMEOUT_SECONDS = 10;

    private const CONNECT_TIMEOUT_SECONDS = 3;

    private const API_PREFIX = '/api/v1';

    /**
     * Whether the integration is switched on and has both a URL and a key.
     */
    public function isEnabled(): bool
    {
        return is_feature_enabled('resolv_integration')
            && filled(app_config('resolv_base_url'))
            && ConfigService::resolvApiKey() !== null;
    }

    /**
     * GET /tickets. Filters: status, priority, application (comma lists), sla, per_page, page.
     *
     * @param  array<string, string|int>  $filters
     */
    public function tickets(array $filters = []): ResolvResponse
    {
        return $this->send('GET', '/tickets', $filters);
    }

    public function ticket(string $reference): ResolvResponse
    {
        return $this->send('GET', '/tickets/'.rawurlencode($reference));
    }

    public function applicationsSummary(): ResolvResponse
    {
        return $this->send('GET', '/applications/summary');
    }

    /**
     * GET /feedback: client ratings, newest first. Filters: application (comma list), per_page, page.
     * Needs the key's feedback:read scope.
     *
     * @param  array<string, string|int>  $filters
     */
    public function feedback(array $filters = []): ResolvResponse
    {
        return $this->send('GET', '/feedback', $filters);
    }

    /**
     * GET /ticket-activity: recent ticket events (opened, assigned, unassigned,
     * status, priority), newest first. Filters: since (at most 24 hours back),
     * application (comma list), limit. Needs the key's tickets:read scope and
     * a Resolv version that has the endpoint (older ones answer 404).
     *
     * @param  array<string, string|int>  $filters
     */
    public function ticketActivity(array $filters = []): ResolvResponse
    {
        return $this->send('GET', '/ticket-activity', $filters);
    }

    /**
     * POST /tickets as an integration: application, subject, description,
     * priority, source and external_ref. A repeat with the same source and
     * external_ref returns the ticket already opened (200) instead of a new one.
     *
     * @param  array<string, mixed>  $ticket
     */
    public function openTicket(array $ticket): ResolvResponse
    {
        return $this->send('POST', '/tickets', $ticket, self::WRITE_TIMEOUT_SECONDS);
    }

    /**
     * POST /tickets/{reference}/events: type (recovered|update), body, internal,
     * external_ref and occurred_at. Never changes the ticket's status.
     *
     * @param  array<string, mixed>  $event
     */
    public function postEvent(string $reference, array $event): ResolvResponse
    {
        return $this->send('POST', '/tickets/'.rawurlencode($reference).'/events', $event, self::WRITE_TIMEOUT_SECONDS);
    }

    /**
     * PATCH /tickets/{reference}: acting_as (the Resolv staff member's email)
     * with any of status (open|pending|resolved), priority and assignee (an
     * email, or null to unassign). Needs the key's tickets:manage scope and a
     * Resolv that has the endpoint (resolv PR #63); an older one answers 405.
     *
     * @param  array<string, mixed>  $changes
     */
    public function updateTicket(string $reference, array $changes): ResolvResponse
    {
        return $this->send('PATCH', '/tickets/'.rawurlencode($reference), $changes, self::WRITE_TIMEOUT_SECONDS);
    }

    /**
     * @param  array<string, mixed>  $payload  query string for GET, JSON body otherwise
     */
    private function send(string $method, string $path, array $payload = [], int $timeout = self::READ_TIMEOUT_SECONDS): ResolvResponse
    {
        if (! $this->isEnabled()) {
            return ResolvResponse::failed('The Resolv integration is off or not configured.');
        }

        try {
            $response = $this->request($timeout)->send($method, ltrim($path, '/'), $method === 'GET'
                ? ['query' => $payload]
                : ['json' => $payload]);
        } catch (Throwable $e) {
            Log::error('Resolv request failed', ['method' => $method, 'path' => $path, 'error' => $e->getMessage()]);

            return ResolvResponse::failed('Resolv could not be reached.');
        }

        return $this->toResponse($response, $method, $path);
    }

    private function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(rtrim((string) app_config('resolv_base_url'), '/').self::API_PREFIX.'/')
            ->withToken((string) ConfigService::resolvApiKey())
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout($timeout);
    }

    private function toResponse(Response $response, string $method, string $path): ResolvResponse
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful()) {
            return new ResolvResponse(true, $response->status(), $body);
        }

        $error = is_string($body['message'] ?? null) ? $body['message'] : 'Resolv answered '.$response->status().'.';

        Log::error('Resolv request was refused', [
            'method' => $method,
            'path' => $path,
            'status' => $response->status(),
            'error' => $error,
        ]);

        return ResolvResponse::failed($error, $response->status());
    }
}
