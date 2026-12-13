<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;

/**
 * A site's Resolv outage tickets for its page, newest first: what became of
 * each (opening, open, joined another site's ticket, or failed and why), and
 * whether Retry is offered.
 */
class OutageTicketHistoryService
{
    /** How many past outages the site page lists. */
    public const SHOWN = 25;

    public const STATE_OPENING = 'opening';

    public const STATE_OPEN = 'open';

    public const STATE_GROUPED = 'grouped';

    public const STATE_FAILED = 'failed';

    /**
     * @return list<array<string, mixed>>
     */
    public function forSite(MonitoredSystem $site, bool $mayRetry): array
    {
        $retryable = $mayRetry && is_feature_enabled('resolv_integration');

        return $site->resolvOutageTickets()
            ->with(['groupedInto.monitoredSystem' => fn ($query) => $query->withTrashed()->select(['id', 'name'])])
            ->latest('down_at')
            ->latest('id')
            ->limit(self::SHOWN)
            ->get()
            ->map(fn (ResolvOutageTicket $ticket): array => [
                'id' => $ticket->id,
                'state' => $this->state($ticket),
                'down_at' => $ticket->down_at,
                'recovered_at' => $ticket->recovered_at,
                'opened_at' => $ticket->opened_at,
                'reference_id' => $ticket->reference_id,
                'ticket_url' => $ticket->ticket_url,
                'last_error' => $ticket->last_error,
                'recovery_posted_at' => $ticket->recovery_posted_at,
                'recovery_error' => $ticket->recovery_error,
                'grouped_into' => $ticket->groupedInto === null ? null : [
                    'site' => $ticket->groupedInto->monitoredSystem?->name,
                    'reference_id' => $ticket->groupedInto->reference_id,
                    'ticket_url' => $ticket->groupedInto->ticket_url,
                ],
                'needs_attention' => $ticket->status === ResolvOutageTicket::STATUS_FAILED || $ticket->recovery_error !== null,
                'retry' => $retryable ? $ticket->retryAction() : null,
            ])
            ->values()
            ->all();
    }

    private function state(ResolvOutageTicket $ticket): string
    {
        return match (true) {
            $ticket->status === ResolvOutageTicket::STATUS_FAILED => self::STATE_FAILED,
            $ticket->status === ResolvOutageTicket::STATUS_PENDING => self::STATE_OPENING,
            $ticket->isGrouped() => self::STATE_GROUPED,
            default => self::STATE_OPEN,
        };
    }
}
