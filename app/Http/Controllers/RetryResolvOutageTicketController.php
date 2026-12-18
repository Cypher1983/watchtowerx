<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ResolvOutageTicket;
use App\Services\Resolv\ResolvOutageService;
use Illuminate\Http\RedirectResponse;

/**
 * Retry on an outage ticket that failed: queued, so the page answers at once
 * and the ticket shows its new state on the next refresh.
 */
class RetryResolvOutageTicketController extends Controller
{
    public function __construct(private readonly ResolvOutageService $outages) {}

    public function __invoke(ResolvOutageTicket $resolvOutageTicket): RedirectResponse
    {
        $this->authorize('manageOutageTicket', $resolvOutageTicket->monitoredSystem()->withTrashed()->firstOrFail());

        if (! is_feature_enabled('resolv_integration')) {
            return back()->with('error', 'The Resolv integration is switched off in Settings.');
        }

        if (! $this->outages->retry($resolvOutageTicket)) {
            return back()->with('error', 'Nothing to retry: this ticket has not failed, or is already being retried.');
        }

        return back()->with('success', 'Retry queued. The ticket shows its new state once Resolv has answered.');
    }
}
