<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * The target of the "Email ISP" links in Telegram down alerts: one site's, or
 * one listing several sites of an ISP from a server's combined alert. Reached
 * by a signed URL rather than a login, as it is opened from a phone's
 * Telegram; it opens the outage email in the mail app, built from the sites
 * as they are now, and records the draft on the ISP's Outage emails tab.
 */
class IspOutageEmailController extends Controller
{
    public function __construct(
        private readonly IspOutageEmailService $outageEmail,
    ) {}

    /** How long the Send button on the preview keeps working. */
    private const SEND_LINK_MINUTES = 60;

    public function __invoke(MonitoredSystem $site): View
    {
        $site->loadMissing(['isp', 'server']);

        abort_if($site->isp === null, 404);

        return $this->show($site->isp, new Collection([$site]), IspOutageEmailService::SEND_ROUTE, ['site' => $site->id]);
    }

    /**
     * The preview's Send button: queues the email, once per outage. Whoever
     * holds the signed link may send it, as anyone in the alert channel may.
     */
    public function send(MonitoredSystem $site): View
    {
        $site->loadMissing(['isp', 'server']);

        abort_if($site->isp === null, 404);

        return $this->queue($site->isp, new Collection([$site]));
    }

    public function group(Request $request, Isp $isp): View
    {
        $ids = (string) $request->query('sites', '');

        return $this->show($isp, $this->sitesOrFail($isp, $ids), IspOutageEmailService::GROUP_SEND_ROUTE, ['isp' => $isp->id, 'sites' => $ids]);
    }

    public function sendGroup(Request $request, Isp $isp): View
    {
        return $this->queue($isp, $this->sitesOrFail($isp, (string) $request->query('sites', '')));
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     * @param  array<string, int|string>  $sendParameters
     */
    private function show(Isp $isp, Collection $sites, string $sendRoute, array $sendParameters): View
    {
        $mailto = $this->outageEmail->mailtoForSites($isp, $sites);

        abort_if($mailto === null, 404);

        // While WatchTowerX sends ISP emails itself: a preview with a Send button,
        // for the sites not emailed yet in this outage.
        if (is_feature_enabled('isp_email_sending')) {
            $pending = $this->outageEmail->notYetSent($sites);

            return view('isp-outage-email.preview', [
                'isp' => $isp,
                'about' => $this->outageEmail->describe($sites),
                'hint' => $this->outageEmail->hintFor($sites),
                'email' => $this->outageEmail->previewForSites($isp, $pending->isEmpty() ? $sites : $pending),
                'sent' => $pending->isEmpty() ? $this->outageEmail->sentFor($sites->first()) : null,
                'sendUrl' => URL::temporarySignedRoute($sendRoute, now()->addMinutes(self::SEND_LINK_MINUTES), $sendParameters),
                'mailto' => $mailto,
            ]);
        }

        $this->outageEmail->recordDraftFor($isp, $sites);

        return view('isp-outage-email.open', [
            'isp' => $isp,
            'hint' => $this->outageEmail->hintFor($sites),
            'about' => $this->outageEmail->describe($sites),
            'mailto' => $mailto,
        ]);
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    private function queue(Isp $isp, Collection $sites): View
    {
        $notification = $this->outageEmail->queueSendFor($isp, $sites, Auth::user());

        abort_if($notification === null, 404);

        return view('isp-outage-email.sent', [
            'isp' => $isp,
            'about' => $this->outageEmail->describe($sites),
            'notification' => $notification,
        ]);
    }

    /**
     * @return Collection<int, MonitoredSystem>
     */
    private function sitesOrFail(Isp $isp, string $ids): Collection
    {
        $sites = $this->outageEmail->groupSites($isp, $ids);

        abort_if($sites->isEmpty(), 404);

        return $sites;
    }
}
