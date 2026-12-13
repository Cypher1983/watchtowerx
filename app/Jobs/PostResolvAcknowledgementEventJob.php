<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ResolvOutageTicket;
use App\Services\Resolv\ResolvClient;
use App\Services\SystemServices\TimezoneService;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Notes on the outage's Resolv ticket, internally, who acknowledged it in
 * WatchTowerX and when. Never changes the ticket. Resolv adds the same note
 * once, so a retry is harmless.
 */
class PostResolvAcknowledgementEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly ResolvOutageTicket $ticket,
        public readonly string $acknowledgedBy,
        public readonly CarbonInterface $acknowledgedAt,
    ) {}

    public function handle(ResolvClient $resolv): void
    {
        if ($this->ticket->reference_id === null) {
            return;
        }

        $response = $resolv->postEvent($this->ticket->reference_id, [
            'type' => 'update',
            'body' => $this->body(),
            'internal' => true,
            'external_ref' => $this->ticket->ticketExternalRef(),
            'occurred_at' => $this->acknowledgedAt->toIso8601String(),
        ]);

        if ($response->ok) {
            return;
        }

        if ($response->status !== null && $response->status >= 400 && $response->status < 500 && $response->status !== 429) {
            $this->fail(new RuntimeException($response->error ?? 'Resolv refused the acknowledgement note.'));

            return;
        }

        throw new RuntimeException($response->error ?? 'Resolv could not be reached.');
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to post a Resolv acknowledgement note', [
            'site_id' => $this->ticket->monitored_system_id,
            'outage_ticket_id' => $this->ticket->id,
            'reference_id' => $this->ticket->reference_id,
            'error' => $exception?->getMessage() ?? 'Unknown error',
        ]);
    }

    private function body(): string
    {
        return "{$this->ticket->monitoredSystem->name} acknowledged in WatchTowerX by {$this->acknowledgedBy} at "
            .TimezoneService::formatForTelegram($this->acknowledgedAt).'.';
    }
}
