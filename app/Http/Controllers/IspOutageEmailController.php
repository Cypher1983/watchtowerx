<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Contracts\View\View;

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

    public function __invoke(MonitoredSystem $site): View
    {
        $site->loadMissing('isp');

        $mailto = $this->outageEmail->mailtoFor($site);

        abort_if($mailto === null, 404);

        $this->outageEmail->recordDraft($site);

        return view('isp-outage-email.open', [
            'site' => $site,
            'mailto' => $mailto,
        ]);
    }
}
