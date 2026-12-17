<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Jobs\SendIspOutageEmailJob;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * The email that tells a site's ISP about an outage: To its support address
 * (info when there is none), CC its outage contacts, our alert contacts picked
 * for the ISP and the site's own CCs, with the site details filled in. An
 * email may list several of the ISP's sites (a server's combined alert); a
 * site is emailed once per outage either way. Telegram cannot open mailto:
 * links, so alerts carry a signed https link that redirects to the mailto: instead.
 */
class IspOutageEmailService
{
    /** How long a link in a Telegram alert keeps working. */
    private const LINK_LIFETIME_DAYS = 7;

    public const ROUTE = 'isp-outage-email';

    public const SEND_ROUTE = 'isp-outage-email.send';

    public const GROUP_ROUTE = 'isp-outage-email.group';

    public const GROUP_SEND_ROUTE = 'isp-outage-email.group.send';

    /** A group link names at most this many sites. */
    private const MAX_GROUP_SITES = 50;

    /** A subject names the sites when there are this many or fewer. */
    private const MAX_SUBJECT_NAMES = 3;

    /** Statuses of an email WatchTowerX sent or is sending. */
    private const SENT_STATUSES = [IspNotification::STATUS_QUEUED, IspNotification::STATUS_SENDING, IspNotification::STATUS_SENT];

    private const PIVOT_OUTAGE = 'isp_notification_sites.outage_started_at';

    public function __construct(
        private readonly IspCauseHint $causeHint,
    ) {}

    /**
     * The mailto: URL, or null when the site has no ISP or the ISP no address.
     */
    public function mailtoFor(MonitoredSystem $site): ?string
    {
        return $this->mailto($this->emailFor($site));
    }

    /**
     * @param  array{to: string, cc: list<string>, subject: string, body: string}|null  $email
     */
    private function mailto(?array $email): ?string
    {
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
        return $site->isp === null ? null : $this->recordDraftFor($site->isp, new Collection([$site]));
    }

    /**
     * The same for an email about several of the ISP's sites: a draft for the
     * sites not drafted yet in this outage, or the latest one when all were.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    public function recordDraftFor(Isp $isp, Collection $sites): ?IspNotification
    {
        return $this->record($isp, $sites, IspNotification::CHANNEL_MAIL_APP, IspNotification::STATUS_DRAFTED, [IspNotification::STATUS_DRAFTED], null);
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
     * current outage, if any, whether it was about the site alone or listed
     * it among others. A failed one does not count, so it can be sent again.
     */
    public function sentFor(MonitoredSystem $site): ?IspNotification
    {
        return $this->covering($site, IspNotification::CHANNEL_APP, self::SENT_STATUSES);
    }

    /**
     * The sites of a list that no email went to yet in their current outage.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return Collection<int, MonitoredSystem>
     */
    public function notYetSent(Collection $sites): Collection
    {
        return $sites->filter(fn (MonitoredSystem $site): bool => $this->sentFor($site) === null)->values();
    }

    /**
     * For the site header's Notify ISP: the email to preview and whether it
     * already went out for this outage. Null unless the site is down, sending
     * is on and the ISP has an address.
     *
     * @return array{to: string, cc: list<string>, subject: string, body: string, hint: array{kind: string, text: string}|null, sent: array{status: string, at: string}|null}|null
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

        return [...$email, 'hint' => $this->causeHint->for($site), 'sent' => $sent === null ? null : [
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
        return $site->isp === null ? null : $this->queueSendFor($site->isp, new Collection([$site]), $by);
    }

    /**
     * The same for one email listing several of the ISP's sites. Sites
     * already emailed about their outage are left out; when all were, the
     * latest email is returned and nothing is sent.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    public function queueSendFor(Isp $isp, Collection $sites, ?User $by): ?IspNotification
    {
        if (! is_feature_enabled('isp_email_sending')) {
            return null;
        }

        $notification = $this->record($isp, $sites, IspNotification::CHANNEL_APP, IspNotification::STATUS_QUEUED, self::SENT_STATUSES, $by);

        if ($notification?->wasRecentlyCreated) {
            SendIspOutageEmailJob::dispatch($notification->id);
        }

        return $notification;
    }

    /**
     * One "Email <ISP>" link per ISP of these sites that has an address: the
     * site's own link when it is the ISP's only one, else a link to one email
     * listing them all.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return list<array{isp: Isp, url: string}>
     */
    public function linksFor(Collection $sites): array
    {
        $links = [];

        foreach ($sites->filter(fn (MonitoredSystem $site): bool => $site->isp !== null)->groupBy('isp_id') as $ofIsp) {
            $isp = $ofIsp->first()->isp;

            if ($this->recipientOf($isp) === null) {
                continue;
            }

            $url = $ofIsp->count() === 1
                ? $this->linkFor($ofIsp->first())
                : URL::temporarySignedRoute(
                    self::GROUP_ROUTE,
                    now()->addDays(self::LINK_LIFETIME_DAYS),
                    ['isp' => $isp->id, 'sites' => $ofIsp->pluck('id')->sort()->implode(',')],
                );

            if ($url !== null) {
                $links[] = ['isp' => $isp, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * The sites a group link names that are still the ISP's, oldest first.
     *
     * @return Collection<int, MonitoredSystem>
     */
    public function groupSites(Isp $isp, string $ids): Collection
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $ids)), fn (int $id): bool => $id > 0));

        if ($ids === [] || count($ids) > self::MAX_GROUP_SITES) {
            return new Collection;
        }

        return MonitoredSystem::with(['isp', 'server'])
            ->where('isp_id', $isp->id)
            ->whereKey($ids)
            ->orderBy('id')
            ->get();
    }

    /**
     * Whether the outage looks like the ISP's, for whoever decides to email it.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return array{kind: string, text: string}|null
     */
    public function hintFor(Collection $sites): ?array
    {
        return $this->causeHint->forSites($sites);
    }

    /**
     * The mailto: URL of an email about several of the ISP's sites, or null
     * when the ISP has no address.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    public function mailtoForSites(Isp $isp, Collection $sites): ?string
    {
        return $this->mailto($this->emailForSites($isp, $sites));
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return array{to: string, cc: list<string>, subject: string, body: string}|null
     */
    public function previewForSites(Isp $isp, Collection $sites): ?array
    {
        return $this->emailForSites($isp, $sites);
    }

    /**
     * The email for the sites not yet covered on this channel, as one row
     * with a pivot row per site and its outage, or the latest that covered
     * them all. The site rows are the lock, so two quick presses record one.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @param  list<string>  $covered  statuses that count as already done
     */
    private function record(Isp $isp, Collection $sites, string $channel, string $status, array $covered, ?User $by): ?IspNotification
    {
        if ($sites->isEmpty() || $this->recipientOf($isp) === null) {
            return null;
        }

        return DB::transaction(function () use ($isp, $sites, $channel, $status, $covered, $by) {
            MonitoredSystem::whereKey($sites->pluck('id')->all())->orderBy('id')->lockForUpdate()->get();

            $pending = $sites->filter(fn (MonitoredSystem $site): bool => $this->covering($site, $channel, $covered) === null)->values();

            if ($pending->isEmpty()) {
                return $this->covering($sites->first(), $channel, $covered);
            }

            $email = $this->emailForSites($isp, $pending);
            $single = $pending->count() === 1 ? $pending->first() : null;
            $servers = $pending->pluck('server_id')->unique();

            $notification = IspNotification::create([
                'isp_id' => $isp->id,
                'monitored_system_id' => $single?->id,
                'server_id' => $single === null && $servers->count() === 1 ? $servers->first() : null,
                'outage_started_at' => $pending->pluck('last_downtime_at')->filter()->min(),
                'channel' => $channel,
                'status' => $status,
                'to_email' => $email['to'],
                'cc' => $email['cc'],
                'subject' => $email['subject'],
                'body' => $email['body'],
                'sent_by_user_id' => $by?->id,
            ]);

            $notification->sites()->attach($pending->mapWithKeys(fn (MonitoredSystem $site): array => [
                $site->id => ['outage_started_at' => $site->last_downtime_at],
            ])->all());

            return $notification;
        });
    }

    /**
     * The latest email on a channel that covered the site's current outage.
     *
     * @param  list<string>  $statuses
     */
    private function covering(MonitoredSystem $site, string $channel, array $statuses): ?IspNotification
    {
        return IspNotification::where('channel', $channel)
            ->whereIn('status', $statuses)
            ->whereHas('sites', fn (Builder $query) => $query
                ->whereKey($site->id)
                ->when(
                    $site->last_downtime_at === null,
                    fn (Builder $query) => $query->whereNull(self::PIVOT_OUTAGE),
                    fn (Builder $query) => $query->where(self::PIVOT_OUTAGE, $site->last_downtime_at),
                ))
            ->latest('id')
            ->first();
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
        return $site->isp === null ? null : $this->emailForSites($site->isp, new Collection([$site]));
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return array{to: string, cc: list<string>, subject: string, body: string}|null
     */
    private function emailForSites(Isp $isp, Collection $sites): ?array
    {
        $to = $this->recipientOf($isp);

        if ($to === null || $sites->isEmpty()) {
            return null;
        }

        return [
            'to' => $to,
            'cc' => $this->ccFor($isp, $sites, $to),
            'subject' => $this->subject($sites),
            'body' => $this->body($isp, $sites),
        ];
    }

    /**
     * The ISP's own outage contacts, then our alert contacts picked for this
     * ISP (active ones), then each site's own: each address once, whatever
     * its case, and never the To address again.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return list<string>
     */
    private function ccFor(Isp $isp, Collection $sites, string $to): array
    {
        $ours = $isp->outageCcContacts()->active()->orderBy('name')->pluck('email')->all();
        $seen = [mb_strtolower($to) => true];
        $cc = [];

        foreach ([...($isp->cc_emails ?? []), ...$ours, ...$sites->flatMap(fn (MonitoredSystem $site): array => $site->isp_cc_emails ?? [])] as $address) {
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
        return $site->isp === null ? null : $this->recipientOf($site->isp);
    }

    private function recipientOf(Isp $isp): ?string
    {
        return $isp->support_email ?: ($isp->info_email ?: null);
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    private function subject(Collection $sites): string
    {
        return 'Service outage – '.$this->describe($sites);
    }

    /**
     * "Customer portal", "Portal and Shop", "4 sites on web-01", "5 sites".
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    public function describe(Collection $sites): string
    {
        $server = $this->sharedServerName($sites);

        if ($sites->count() > 1 && $server !== null) {
            return "{$sites->count()} sites on {$server}";
        }

        if ($sites->count() > self::MAX_SUBJECT_NAMES) {
            return "{$sites->count()} sites";
        }

        $names = $sites->pluck('name');

        return $names->count() === 1 ? (string) $names->first() : $names->slice(0, -1)->implode(', ').' and '.$names->last();
    }

    /**
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    private function body(Isp $isp, Collection $sites): string
    {
        $server = $this->sharedServerName($sites);
        $lines = [
            'Hello '.$isp->name.' support,',
            '',
            $sites->count() === 1
                ? 'We are seeing an outage on a service carried by your network:'
                : 'We are seeing an outage on '.$sites->count().' services carried by your network'.($server === null ? '' : ', all on our server '.$server).':',
        ];

        foreach ($sites as $site) {
            array_push($lines, '', ...$this->siteLines($site));
        }

        array_push($lines, '', 'Please investigate and let us know of any known issue or a reference number.', '', 'Thank you');

        // Mail clients expect CRLF line breaks in a mailto: body.
        return implode("\r\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function siteLines(MonitoredSystem $site): array
    {
        $lines = [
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

        return $lines;
    }

    /**
     * The server all these sites run on, when they share one.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    private function sharedServerName(Collection $sites): ?string
    {
        $servers = $sites->pluck('server_id')->unique();

        return $servers->count() === 1 && $servers->first() !== null ? $sites->first()->server?->name : null;
    }
}
