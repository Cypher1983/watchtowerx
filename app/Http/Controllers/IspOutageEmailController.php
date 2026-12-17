<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * The target of the "Email ISP" link in Telegram down alerts. Reached by a
 * signed URL rather than a login, as it is opened from a phone's Telegram;
 * it opens the outage email in the mail app, built from the site as it is now,
 * and records the draft on the ISP's Notifications tab.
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
        $site->loadMissing('isp');

        $mailto = $this->outageEmail->mailtoFor($site);

        abort_if($mailto === null, 404);

        // While WatchTowerX sends ISP emails itself: a preview with a Send button.
        if (is_feature_enabled('isp_email_sending')) {
            return view('isp-outage-email.preview', [
                'site' => $site,
                'email' => $this->outageEmail->previewFor($site),
                'sent' => $this->outageEmail->sentFor($site),
                'sendUrl' => URL::temporarySignedRoute(
                    IspOutageEmailService::SEND_ROUTE,
                    now()->addMinutes(self::SEND_LINK_MINUTES),
                    ['site' => $site->id],
                ),
                'mailto' => $mailto,
            ]);
        }

        $this->outageEmail->recordDraft($site);

        return view('isp-outage-email.open', [
            'site' => $site,
            'mailto' => $mailto,
        ]);
    }

    /**
     * The preview's Send button: queues the email, once per outage. Whoever
     * holds the signed link may send it, as anyone in the alert channel may.
     */
    public function send(MonitoredSystem $site): View
    {
        $site->loadMissing('isp');

        $notification = $this->outageEmail->queueSend($site, Auth::user());

        abort_if($notification === null, 404);

        return view('isp-outage-email.sent', [
            'site' => $site,
            'notification' => $notification,
        ]);
    }
}
