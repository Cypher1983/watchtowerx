<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Services\Resolv\ResolvOutageService;
use Illuminate\Http\RedirectResponse;

/**
 * Open ticket on the site page, for an outage that has none: queued, so the
 * page answers at once and the header shows "Opening…" until Resolv answers.
 */
class OpenResolvOutageTicketController extends Controller
{
    public function __construct(private readonly ResolvOutageService $outages) {}

    public function __invoke(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('manageOutageTicket', $monitoredSite);

        if (! is_feature_enabled('resolv_integration')) {
            return back()->with('error', 'The Resolv integration is switched off in Settings.');
        }

        if ($this->outages->openFor($monitoredSite) === null) {
            return back()->with('error', 'No ticket to open: the site is not down with an alerted outage, is not linked to Resolv, or its outage has a ticket already.');
        }

        return back()->with('success', 'Opening the Resolv ticket. The header shows it once Resolv has answered.');
    }
}
