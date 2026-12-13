<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ResolvOutageTicket;
use App\Services\Resolv\ResolvClient;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Notes on the outage's Resolv ticket that the system is back up. Never closes
 * the ticket: an agent in Resolv decides when it is resolved.
 */
class PostResolvRecoveryEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly ResolvOutageTicket $ticket) {}

    public function handle(ResolvClient $resolv): void
    {
        if ($this->ticket->recovery_posted_at !== null || $this->ticket->reference_id === null || $this->ticket->recovered_at === null) {
            return;
        }

        $response = $resolv->postEvent($this->ticket->reference_id, [
            'type' => 'recovered',
            'body' => $this->body(),
            'internal' => true,
            'external_ref' => $this->ticket->ticketExternalRef(),
            'occurred_at' => $this->ticket->recovered_at->toIso8601String(),
        ]);

        if ($response->ok) {
            $this->ticket->update(['recovery_posted_at' => now(), 'recovery_error' => null]);

            return;
        }

        if ($response->status !== null && $response->status >= 400 && $response->status < 500 && $response->status !== 429) {
            $this->fail(new RuntimeException($response->error ?? 'Resolv refused the recovery event.'));

            return;
        }

        throw new RuntimeException($response->error ?? 'Resolv could not be reached.');
    }

    public function failed(?Throwable $exception): void
    {
        $error = $exception?->getMessage() ?? 'Unknown error';

        $this->ticket->update(['recovery_error' => $error]);

        Log::error('Failed to post a Resolv recovery event', [
            'site_id' => $this->ticket->monitored_system_id,
            'outage_ticket_id' => $this->ticket->id,
            'reference_id' => $this->ticket->reference_id,
            'error' => $error,
        ]);
    }

    private function body(): string
    {
        $name = $this->ticket->monitoredSystem->name;
        $minutes = max(1, (int) round($this->ticket->down_at->diffInMinutes($this->ticket->recovered_at)));

        return "{$name} recovered at ".TimezoneService::formatForTelegram($this->ticket->recovered_at)
            ." after {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').' down.';
    }
}
