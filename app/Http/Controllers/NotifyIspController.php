<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notify ISP on the site page: sends the outage email the header previewed,
 * once per outage, through the queue. The ISP's Outage emails tab shows when
 * it went out, or why it could not.
 */
class NotifyIspController extends Controller
{
    public function __construct(private readonly IspOutageEmailService $outageEmail) {}

    public function __invoke(Request $request, MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('notifyIsp', $monitoredSite);

        if (! is_feature_enabled('isp_email_sending')) {
            return back()->with('error', 'Sending ISP outage emails is switched off in Settings.');
        }

        $monitoredSite->loadMissing('isp');

        if ($monitoredSite->is_online !== false) {
            return back()->with('error', 'The site is up: there is no outage to tell the ISP about.');
        }

        $notification = $this->outageEmail->queueSend($monitoredSite, $request->user());

        if ($notification === null) {
            return back()->with('error', 'The site\'s ISP has no support or info email address.');
        }

        return $notification->wasRecentlyCreated
            ? back()->with('success', "Sending the outage email to {$notification->to_email}.")
            : back()->with('success', 'The ISP was already emailed about this outage, so nothing more was sent.');
    }
}
