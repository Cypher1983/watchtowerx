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
 * Opens the Resolv ticket for one outage. Safe to retry: Resolv returns the
 * ticket already opened for the same source and external_ref.
 */
class OpenResolvOutageTicketJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const PRIORITY = 'urgent';

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly ResolvOutageTicket $ticket) {}

    public function handle(ResolvClient $resolv): void
    {
        if ($this->ticket->status === ResolvOutageTicket::STATUS_OPENED) {
            return;
        }

        $system = $this->ticket->monitoredSystem;

        $response = $resolv->openTicket([
            'application' => $this->ticket->application_slug,
            'subject' => "{$system->name} is down",
            'description' => $this->description(),
            'priority' => self::PRIORITY,
            'source' => ResolvOutageTicket::SOURCE,
            'external_ref' => $this->ticket->externalRef(),
        ]);

        if ($response->ok) {
            $this->ticket->update([
                'status' => ResolvOutageTicket::STATUS_OPENED,
                'reference_id' => $response->body['reference_id'] ?? null,
                'ticket_url' => $response->body['url'] ?? null,
                'opened_at' => now(),
                'last_error' => null,
            ]);

            // The system came back while the ticket was still being opened.
            if ($this->ticket->recovered_at !== null) {
                PostResolvRecoveryEventJob::dispatch($this->ticket);
            }

            // Outages on the same server that joined this ticket while it was opening.
            $this->ticket->groupMembers()
                ->where('status', ResolvOutageTicket::STATUS_PENDING)
                ->each(fn (ResolvOutageTicket $member) => PostResolvGroupedOutageJob::dispatch($member));

            return;
        }

        // Resolv refused the ticket itself (bad slug, missing scope): retrying cannot help.
        if ($response->status !== null && $response->status >= 400 && $response->status < 500 && $response->status !== 429) {
            $this->fail(new RuntimeException($response->error ?? 'Resolv refused the ticket.'));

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

        // Outages waiting to join this ticket have nothing to join.
        $this->ticket->groupMembers()
            ->where('status', ResolvOutageTicket::STATUS_PENDING)
            ->update(['status' => ResolvOutageTicket::STATUS_FAILED, 'last_error' => 'The shared ticket could not be opened: '.$error]);

        Log::error('Failed to open a Resolv outage ticket', [
            'site_id' => $this->ticket->monitored_system_id,
            'outage_ticket_id' => $this->ticket->id,
            'error' => $error,
        ]);
    }

    private function description(): string
    {
        $system = $this->ticket->monitoredSystem;
        $lines = ['Outage confirmed by WatchTowerX at '.TimezoneService::formatForTelegram($this->ticket->down_at).'.'];

        if (filled($system->last_error)) {
            $lines[] = "Last error: {$system->last_error}";
        }

        if ($system->last_checked_at !== null) {
            $lines[] = 'Last check: '.TimezoneService::formatForTelegram($system->last_checked_at).'.';
        }

        return implode("\n", $lines);
    }
}
