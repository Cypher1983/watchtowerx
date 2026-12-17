<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Jobs\SendIspOutageEmailJob;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * The email that tells a site's ISP about an outage: To its support address
 * (info when there is none), CC its outage contacts, our alert contacts picked
 * for the ISP and the site's own CCs, with the site details filled in. Telegram cannot open mailto: links, so alerts carry a signed
 * https link that redirects to the mailto: instead.
 */
class IspOutageEmailService
{
    /** How long a link in a Telegram alert keeps working. */
    private const LINK_LIFETIME_DAYS = 7;

    public const ROUTE = 'isp-outage-email';

    public const SEND_ROUTE = 'isp-outage-email.send';

    /**
     * The mailto: URL, or null when the site has no ISP or the ISP no address.
     */
    public function mailtoFor(MonitoredSystem $site): ?string
    {
        $email = $this->emailFor($site);

        if ($email === null) {
            return null;
        }

        $query = array_filter([
            'cc' => implode(',', $email['cc']),
            'subject' => $email['subject'],
            'body' => $email['body'],
        ]);

        // rawurlencode, not http_build_query: mail clients read "+" literally.
        $pairs = array_map(
            fn (string $key, string $value): string => $key.'='.rawurlencode($value),
            array_keys($query),
            $query,
        );

        return 'mailto:'.rawurlencode($email['to']).'?'.implode('&', $pairs);
    }

    /**
     * Records that the outage email was opened as a draft in someone's mail
     * app: once per site and outage, however often the link is opened.
     * Whether it was then sent is not known. Null when there is no one to email.
     */
    public function recordDraft(MonitoredSystem $site): ?IspNotification
    {
        $email = $this->emailFor($site);

        if ($email === null) {
            return null;
        }

        return DB::transaction(function () use ($site, $email) {
            // The site's row is the lock, so two quick opens record one draft.
            MonitoredSystem::whereKey($site->id)->lockForUpdate()->first();

            $existing = IspNotification::where('monitored_system_id', $site->id)
                ->where('channel', IspNotification::CHANNEL_MAIL_APP)
                ->when(
                    $site->last_downtime_at === null,
                    fn ($query) => $query->whereNull('outage_started_at'),
                    fn ($query) => $query->where('outage_started_at', $site->last_downtime_at),
                )
                ->first();

            return $existing ?? IspNotification::create([
                'isp_id' => $site->isp_id,
                'monitored_system_id' => $site->id,
                'outage_started_at' => $site->last_downtime_at,
                'channel' => IspNotification::CHANNEL_MAIL_APP,
                'status' => IspNotification::STATUS_DRAFTED,
                'to_email' => $email['to'],
                'cc' => $email['cc'],
                'subject' => $email['subject'],
                'body' => $email['body'],
            ]);
        });
    }

    /**
     * The outage email as WatchTowerX would send it, for a preview; null when
     * there is no one to email.
     *
     * @return array{to: string, cc: list<string>, subject: string, body: string}|null
     */
    public function previewFor(MonitoredSystem $site): ?array
    {
        return $this->emailFor($site);
    }

    /**
     * The email WatchTowerX already sent, or is sending, about the site's
     * current outage, if any. A failed one does not count, so it can be sent again.
     */
    public function sentFor(MonitoredSystem $site): ?IspNotification
    {
        return $this->appEmails($site)
            ->whereIn('status', [IspNotification::STATUS_QUEUED, IspNotification::STATUS_SENDING, IspNotification::STATUS_SENT])
            ->latest('id')
            ->first();
    }

    /**
     * For the site header's Notify ISP: the email to preview and whether it
     * already went out for this outage. Null unless the site is down, sending
     * is on and the ISP has an address.
     *
     * @return array{to: string, cc: list<string>, subject: string, body: string, sent: array{status: string, at: string}|null}|null
     */
    public function forSiteHeader(MonitoredSystem $site): ?array
    {
        if ($site->is_online !== false || ! is_feature_enabled('isp_email_sending')) {
            return null;
        }

        $email = $this->emailFor($site);

        if ($email === null) {
            return null;
        }

        $sent = $this->sentFor($site);

        return [...$email, 'sent' => $sent === null ? null : [
            'status' => $sent->status,
            'at' => $sent->created_at->toIso8601String(),
        ]];
    }

    /**
     * Queues the outage email to be sent by WatchTowerX: once per site and
     * outage, so a second press returns the first (wasRecentlyCreated false).
     * Null while sending is off in Settings or there is no one to email.
     */
    public function queueSend(MonitoredSystem $site, ?User $by): ?IspNotification
    {
        $email = $this->emailFor($site);

        if ($email === null || ! is_feature_enabled('isp_email_sending')) {
            return null;
        }

        $notification = DB::transaction(function () use ($site, $email, $by) {
            // The site's row is the lock, so two quick presses send one email.
            MonitoredSystem::whereKey($site->id)->lockForUpdate()->first();

            return $this->sentFor($site) ?? IspNotification::create([
                'isp_id' => $site->isp_id,
                'monitored_system_id' => $site->id,
                'outage_started_at' => $site->last_downtime_at,
                'channel' => IspNotification::CHANNEL_APP,
                'status' => IspNotification::STATUS_QUEUED,
                'to_email' => $email['to'],
                'cc' => $email['cc'],
                'subject' => $email['subject'],
                'body' => $email['body'],
                'sent_by_user_id' => $by?->id,
            ]);
        });

        if ($notification->wasRecentlyCreated) {
            SendIspOutageEmailJob::dispatch($notification->id);
        }

        return $notification;
    }

    /**
     * @return Builder<IspNotification>
     */
    private function appEmails(MonitoredSystem $site): Builder
    {
        return IspNotification::where('monitored_system_id', $site->id)
            ->where('channel', IspNotification::CHANNEL_APP)
            ->when(
                $site->last_downtime_at === null,
                fn ($query) => $query->whereNull('outage_started_at'),
                fn ($query) => $query->where('outage_started_at', $site->last_downtime_at),
            );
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

    /**
     * @return array{to: string, cc: list<string>, subject: string, body: string}|null
     */
    private function emailFor(MonitoredSystem $site): ?array
    {
        $to = $this->recipient($site);

        if ($to === null) {
            return null;
        }

        return [
            'to' => $to,
            'cc' => $this->ccFor($site, $to),
            'subject' => $this->subject($site),
            'body' => $this->body($site),
        ];
    }

    /**
     * The ISP's own outage contacts, then our alert contacts picked for this
     * ISP (active ones), then the site's own: each address once, whatever
     * its case, and never the To address again.
     *
     * @return list<string>
     */
    private function ccFor(MonitoredSystem $site, string $to): array
    {
        $ours = $site->isp->outageCcContacts()->active()->orderBy('name')->pluck('email')->all();
        $seen = [mb_strtolower($to) => true];
        $cc = [];

        foreach ([...($site->isp->cc_emails ?? []), ...$ours, ...($site->isp_cc_emails ?? [])] as $address) {
            $key = is_string($address) ? mb_strtolower(trim($address)) : '';

            if ($key === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $cc[] = trim($address);
        }

        return $cc;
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
