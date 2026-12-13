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
 * Notes on a shared outage ticket that another system on the same server went
 * down too, and records that ticket as this outage's own. Waits for the shared
 * ticket to be opened: OpenResolvOutageTicketJob dispatches it again then.
 * Safe to retry: Resolv deduplicates events on external_ref.
 */
class PostResolvGroupedOutageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly ResolvOutageTicket $ticket) {}

    public function handle(ResolvClient $resolv): void
    {
        $shared = $this->ticket->groupedInto;

        if ($this->ticket->status === ResolvOutageTicket::STATUS_OPENED || $shared?->reference_id === null) {
            return;
        }

        $response = $resolv->postEvent($shared->reference_id, [
            'type' => 'update',
            'body' => $this->body($shared),
            'internal' => true,
            'external_ref' => $this->ticket->ticketExternalRef(),
            'occurred_at' => $this->ticket->down_at->toIso8601String(),
        ]);

        if ($response->ok) {
            $this->ticket->update([
                'status' => ResolvOutageTicket::STATUS_OPENED,
                'reference_id' => $shared->reference_id,
                'ticket_url' => $shared->ticket_url,
                'opened_at' => now(),
                'last_error' => null,
            ]);

            // It came back before the note went in: note the recovery too.
            if ($this->ticket->recovered_at !== null) {
                PostResolvRecoveryEventJob::dispatch($this->ticket);
            }

            return;
        }

        if ($response->status !== null && $response->status >= 400 && $response->status < 500 && $response->status !== 429) {
            $this->fail(new RuntimeException($response->error ?? 'Resolv refused the note.'));

            return;
        }

        throw new RuntimeException($response->error ?? 'Resolv could not be reached.');
    }

    /**
     * Runs once the job gives up; the outage still alerts by Telegram and email.
     */
    public function failed(?Throwable $exception): void
    {
        $error = $exception?->getMessage() ?? 'Unknown error';

        $this->ticket->update(['status' => ResolvOutageTicket::STATUS_FAILED, 'last_error' => $error]);

        Log::error('Failed to note a grouped outage on its Resolv ticket', [
            'site_id' => $this->ticket->monitored_system_id,
            'outage_ticket_id' => $this->ticket->id,
            'grouped_into_id' => $this->ticket->grouped_into_id,
            'error' => $error,
        ]);
    }

    private function body(ResolvOutageTicket $shared): string
    {
        return "Also down: {$this->ticket->monitoredSystem->name}, on the same server as {$shared->monitoredSystem->name}, since "
            .TimezoneService::formatForTelegram($this->ticket->down_at).'.';
    }
}
