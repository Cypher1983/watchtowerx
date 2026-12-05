<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Support\Facades\URL;

/**
 * The email that tells a site's ISP about an outage: To its support address
 * (info when there is none), CC its outage contacts, with the site details
 * filled in. Telegram cannot open mailto: links, so alerts carry a signed
 * https link that redirects to the mailto: instead.
 */
class IspOutageEmailService
{
    /** How long a link in a Telegram alert keeps working. */
    private const LINK_LIFETIME_DAYS = 7;

    public const ROUTE = 'isp-outage-email';

    /**
     * The mailto: URL, or null when the site has no ISP or the ISP no address.
     */
    public function mailtoFor(MonitoredSystem $site): ?string
    {
        $to = $this->recipient($site);

        if ($to === null) {
            return null;
        }

        $query = array_filter([
            'cc' => implode(',', $site->isp->cc_emails ?? []),
            'subject' => $this->subject($site),
            'body' => $this->body($site),
        ]);

        // rawurlencode, not http_build_query: mail clients read "+" literally.
        $pairs = array_map(
            fn (string $key, string $value): string => $key.'='.rawurlencode($value),
            array_keys($query),
            $query,
        );

        return 'mailto:'.rawurlencode($to).'?'.implode('&', $pairs);
    }

    /**
     * A signed, expiring link to the redirect, or null when there is no one to email.
     */
    public function linkFor(MonitoredSystem $site): ?string
    {
        if ($this->recipient($site) === null) {
            return null;
        }

        return URL::temporarySignedRoute(
            self::ROUTE,
            now()->addDays(self::LINK_LIFETIME_DAYS),
            ['site' => $site->id],
        );
    }

    private function recipient(MonitoredSystem $site): ?string
    {
        $isp = $site->isp;

        return $isp?->support_email ?: ($isp?->info_email ?: null);
    }

    private function subject(MonitoredSystem $site): string
    {
        return "Service outage – {$site->name}";
    }

    private function body(MonitoredSystem $site): string
    {
        $lines = [
            'Hello '.$site->isp->name.' support,',
            '',
            'We are seeing an outage on a service carried by your network:',
            '',
            'Site: '.$site->name,
            'URL: '.$site->url,
        ];

        if ($site->last_downtime_at !== null) {
            $lines[] = 'Down since: '.TimezoneService::formatForTelegram($site->last_downtime_at);
        }

        $lines[] = 'Consecutive failed checks: '.$site->consecutive_failures;

        $lastError = $site->errors()->latest('occurred_at')->first();

        if ($lastError !== null) {
            $lines[] = 'Last error: '.$lastError->error_message;
        }

        array_push($lines, '', 'Please investigate and let us know of any known issue or a reference number.', '', 'Thank you');

        // Mail clients expect CRLF line breaks in a mailto: body.
        return implode("\r\n", $lines);
    }
}
