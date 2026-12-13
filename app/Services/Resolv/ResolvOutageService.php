<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvAcknowledgementEventJob;
use App\Jobs\PostResolvGroupedOutageJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Turns WatchTowerX outages into Resolv tickets: one ticket per outage, opened
 * on the first confirmed down alert. Reminders never open another. Outages that
 * begin within minutes of each other on one server share the first one's
 * ticket: each later one is noted on it instead of opening its own.
 */
class ResolvOutageService
{
    /** How close together outages on one server must begin to share a ticket. */
    private const GROUP_WINDOW_MINUTES = 2;

    /**
     * Called once per outage, when its first down alert goes out.
     */
    public function outageConfirmed(MonitoredSystem $system): ?ResolvOutageTicket
    {
        if (! is_feature_enabled('resolv_integration') || blank($system->resolv_application_slug)) {
            return null;
        }

        if ($system->resolvOutageTickets()->ongoing()->exists()) {
            return null;
        }

        $ticket = $this->createTicket($system);
        $this->queueTicket($ticket);

        return $ticket;
    }

    /**
     * Whether someone may open a ticket by hand for the system's outage: one
     * the monitor alerted over HTTP, so its recovery will be posted, with no
     * ticket yet (e.g. it began while the integration was off or before the
     * site was linked to Resolv). A ticket that failed has Retry instead.
     */
    public function canOpenFor(MonitoredSystem $system): bool
    {
        return is_feature_enabled('resolv_integration')
            && filled($system->resolv_application_slug)
            && $system->is_active
            && $system->http_online === false
            && $system->last_alert_sent_at !== null
            && ! $system->resolvOutageTickets()->ongoing()->exists();
    }

    /**
     * Opens a ticket by hand for the system's outage, the way its first down
     * alert would have: a ticket of its own, or a note on a neighbour's.
     * The system's row is locked while it checks, so two clicks open one
     * ticket. Null when it cannot be opened (see canOpenFor()).
     */
    public function openFor(MonitoredSystem $system): ?ResolvOutageTicket
    {
        if (! $this->canOpenFor($system)) {
            return null;
        }

        $ticket = DB::transaction(function () use ($system): ?ResolvOutageTicket {
            MonitoredSystem::query()->whereKey($system->id)->lockForUpdate()->first();

            return $system->resolvOutageTickets()->ongoing()->exists() ? null : $this->createTicket($system);
        });

        if ($ticket !== null) {
            $this->queueTicket($ticket);
        }

        return $ticket;
    }

    private function createTicket(MonitoredSystem $system): ResolvOutageTicket
    {
        $downAt = $system->last_downtime_at ?? now();

        return $system->resolvOutageTickets()->create([
            'grouped_into_id' => $this->sharedOutage($system, $downAt)?->id,
            'application_slug' => $system->resolv_application_slug,
            'status' => ResolvOutageTicket::STATUS_PENDING,
            'down_at' => $downAt,
        ]);
    }

    private function queueTicket(ResolvOutageTicket $ticket): void
    {
        $shared = $ticket->groupedInto;

        if ($shared === null) {
            OpenResolvOutageTicketJob::dispatch($ticket);
        } elseif ($shared->status === ResolvOutageTicket::STATUS_OPENED) {
            PostResolvGroupedOutageJob::dispatch($ticket);
        }
        // Otherwise the shared ticket is still opening; its job notes this outage once it is open.
    }

    /**
     * The ongoing outage, with its own ticket, of another system on the same
     * server that began within GROUP_WINDOW_MINUTES of $downAt: the earliest if
     * several. A ticket that failed to open is never shared.
     */
    private function sharedOutage(MonitoredSystem $system, CarbonInterface $downAt): ?ResolvOutageTicket
    {
        $neighbours = MonitoredSystem::query()
            ->sharingServerWith($system)
            ->whereKeyNot($system->id)
            ->pluck('id');

        if ($neighbours->isEmpty()) {
            return null;
        }

        return ResolvOutageTicket::query()
            ->whereIn('monitored_system_id', $neighbours)
            ->ongoing()
            ->whereNull('grouped_into_id')
            ->where('status', '!=', ResolvOutageTicket::STATUS_FAILED)
            ->whereBetween('down_at', [
                $downAt->copy()->subMinutes(self::GROUP_WINDOW_MINUTES),
                $downAt->copy()->addMinutes(self::GROUP_WINDOW_MINUTES),
            ])
            ->orderBy('down_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Called when a system that alerted down is back up. Runs whether or not the
     * integration is still on, so an outage opened earlier is always closed out
     * locally; the event itself is only posted while it is on.
     */
    public function outageRecovered(MonitoredSystem $system): void
    {
        $ticket = $system->resolvOutageTickets()->ongoing()->latest('id')->first();

        if ($ticket === null) {
            return;
        }

        $ticket->update(['recovered_at' => now()]);

        // Still opening: OpenResolvOutageTicketJob posts the recovery once it has a reference.
        if ($ticket->status === ResolvOutageTicket::STATUS_OPENED && is_feature_enabled('resolv_integration')) {
            PostResolvRecoveryEventJob::dispatch($ticket);
        }
    }

    /**
     * Called when someone acknowledges the outage in WatchTowerX: notes it on
     * the outage's ticket once that is open. A ticket still opening, or one
     * that failed, gets no note; the acknowledgement stays in WatchTowerX.
     */
    public function outageAcknowledged(MonitoredSystem $system, User $user): void
    {
        if (! is_feature_enabled('resolv_integration')) {
            return;
        }

        $ticket = $system->resolvOutageTickets()->ongoing()->latest('id')->first();

        if ($ticket?->status !== ResolvOutageTicket::STATUS_OPENED || $ticket->reference_id === null) {
            return;
        }

        PostResolvAcknowledgementEventJob::dispatch($ticket, $user->name, now());
    }

    /**
     * Queues again the step that failed for an outage: opening its ticket,
     * noting it on the ticket it joined, or posting its recovery. The ticket is
     * claimed with a conditional update first, so pressing Retry twice queues
     * one job. False when there is nothing to retry or the integration is off.
     */
    public function retry(ResolvOutageTicket $ticket): bool
    {
        if (! is_feature_enabled('resolv_integration')) {
            return false;
        }

        return match ($ticket->retryAction()) {
            ResolvOutageTicket::RETRY_OPEN => $this->retryOpen($ticket),
            ResolvOutageTicket::RETRY_GROUP_NOTE => $this->retryGroupNote($ticket),
            ResolvOutageTicket::RETRY_RECOVERY => $this->retryRecovery($ticket),
            default => false,
        };
    }

    private function retryOpen(ResolvOutageTicket $ticket): bool
    {
        $claimed = DB::transaction(function () use ($ticket): bool {
            if (! $this->claim($ticket, ['status' => ResolvOutageTicket::STATUS_FAILED], ['status' => ResolvOutageTicket::STATUS_PENDING, 'last_error' => null])) {
                return false;
            }

            // Outages that gave up with it are noted on it once it opens.
            $ticket->groupMembers()
                ->where('status', ResolvOutageTicket::STATUS_FAILED)
                ->update(['status' => ResolvOutageTicket::STATUS_PENDING, 'last_error' => null]);

            return true;
        });

        if ($claimed) {
            OpenResolvOutageTicketJob::dispatch($ticket->refresh());
        }

        return $claimed;
    }

    private function retryGroupNote(ResolvOutageTicket $ticket): bool
    {
        if (! $this->claim($ticket, ['status' => ResolvOutageTicket::STATUS_FAILED], ['status' => ResolvOutageTicket::STATUS_PENDING, 'last_error' => null])) {
            return false;
        }

        PostResolvGroupedOutageJob::dispatch($ticket->refresh());

        return true;
    }

    private function retryRecovery(ResolvOutageTicket $ticket): bool
    {
        if (! $this->claim($ticket, ['recovery_posted_at' => null], ['recovery_error' => null], 'recovery_error')) {
            return false;
        }

        PostResolvRecoveryEventJob::dispatch($ticket->refresh());

        return true;
    }

    /**
     * Updates the ticket only while it is still in the state the retry was
     * offered for; true when this call made the change.
     *
     * @param  array<string, mixed>  $while
     * @param  array<string, mixed>  $changes
     */
    private function claim(ResolvOutageTicket $ticket, array $while, array $changes, ?string $notNull = null): bool
    {
        return ResolvOutageTicket::query()
            ->whereKey($ticket->id)
            ->where($while)
            ->when($notNull, fn ($query, string $column) => $query->whereNotNull($column))
            ->update($changes) === 1;
    }
}
