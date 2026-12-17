<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * The Telegram text of site down and up alerts, for one site or for several
 * on one server: a first line that says it all ("Customer portal is DOWN ·
 * 3 min", "web-01: all 3 sites DOWN · 3 min"), then a few short lines with
 * exact times and links. MarkdownV2; every dynamic value is escaped.
 */
class SiteAlertMessage
{
    private const MINUTES_PER_HOUR = 60;

    private const MINUTES_PER_DAY = 1440;

    /** "13 Dec 14:02 SAST": exact, in the app's timezone. */
    private const TIME_FORMAT = 'j M H:i T';

    /** The recovery time when it falls on the day the outage started. */
    private const SAME_DAY_TIME_FORMAT = 'H:i T';

    /** What to look at first, by the check's error type. */
    private const HINTS = [
        'DnsError' => 'The domain did not resolve: check its DNS records and that the domain has not expired.',
        'TimeoutError' => 'Nothing answered in time: the server may be down, overloaded or behind a firewall.',
        'ConnectionRefusedError' => 'The server refused the connection: check the web server is running.',
        'ServerError' => 'The site answered with a server error: check the application logs.',
        'ClientError' => 'The site refused the check: look for a changed URL, a login wall or a firewall rule.',
        'BlockedAddress' => 'The address now points to a private network, so it is not checked.',
    ];

    public function __construct(
        private readonly TelegramService $telegram,
        private readonly IspOutageEmailService $outageEmail,
    ) {}

    public function down(MonitoredSystem $site, bool $isReminder, ?Error $lastError): string
    {
        $state = $isReminder ? 'is still DOWN' : 'is DOWN';
        $lines = [
            ($isReminder ? '⏰' : '🚨').' *'.$this->escape($this->title($site->name, $state, $this->downFor($site))).'*',
            $this->escape($site->url),
        ];

        if ($lastError?->error_message) {
            $lines[] = '*Cause:* '.$this->escape($lastError->error_message);
        }

        $where = $this->whereLine($site);
        if ($where !== null) {
            $lines[] = $where;
        }

        if ($site->last_downtime_at) {
            $lines[] = '*Down since:* '.$this->escape($this->time($site->last_downtime_at));
        }

        $hint = $lastError === null ? null : (self::HINTS[(string) $lastError->error_type] ?? null);
        if ($hint !== null) {
            $lines[] = '_'.$this->escape($hint).'_';
        }

        $ticket = $site->resolvOutageTickets()->ongoing()->whereNotNull('ticket_url')->latest('id')->first();

        $links = [['Open in WatchTowerX', $this->siteUrl($site)]];
        if ($ticket !== null) {
            $links[] = [trim('Ticket '.$ticket->reference_id), (string) $ticket->ticket_url];
        }
        $ispEmail = $site->isp ? $this->outageEmail->linkFor($site) : null;
        if ($ispEmail !== null) {
            $links[] = ['📧 Email '.$site->isp->name, $ispEmail];
        }
        $lines[] = $this->links($links);

        return implode("\n", $lines);
    }

    /**
     * A reminder as a reply to the outage's post: the post already says what
     * and where, so only how long, and the cause in case it changed.
     */
    public function reminderReply(MonitoredSystem $site, ?Error $lastError): string
    {
        $downFor = $this->downFor($site);
        $lines = ['⏰ *'.$this->escape('Still DOWN'.($downFor === null ? '' : ' · '.$downFor)).'*'];

        if ($lastError?->error_message) {
            $lines[] = '*Cause:* '.$this->escape($lastError->error_message);
        }

        return implode("\n", $lines);
    }

    /**
     * The outage's post once the site is back: its title line becomes
     * "✅ Customer portal recovered · down 30 min"; the rest stays as sent.
     *
     * @param  string  $original  the post's text as sent (MarkdownV2)
     */
    public function recovered(string $original, MonitoredSystem $site, ?CarbonInterface $downAt): string
    {
        $downAt ??= $site->last_downtime_at;
        $state = $site->is_online ? 'recovered' : 'answers again';
        $title = '✅ *'.$this->escape($this->title($site->name, $state, $downAt === null ? null : 'down '.$this->ago($downAt))).'*';

        $lines = explode("\n", $original);
        foreach ($lines as $i => $line) {
            if (str_starts_with($line, '🚨 ') || str_starts_with($line, '⏰ ')) {
                $lines[$i] = $title;

                return implode("\n", $lines);
            }
        }

        return $title."\n".$original;
    }

    /**
     * A reminder for several sites as a reply to their shared post.
     *
     * @param  Collection<int, MonitoredSystem>  $down
     */
    public function serverReminderReply(Collection $down, string $serverLabel): string
    {
        $since = $this->earliestDowntime($down);

        return '⏰ *'.$this->escape($this->title($serverLabel.':', $down->count().' sites still DOWN', $since === null ? null : $this->ago($since))).'*';
    }

    /**
     * A shared post with this site's line ticked: "✅ [Shop](…) · HTTP 502".
     *
     * @param  string  $text  the post's text as it stands (MarkdownV2)
     */
    public function tickRecovered(string $text, MonitoredSystem $site): string
    {
        $line = '• ['.$this->escape($site->name).'](';

        return implode("\n", array_map(
            fn (string $each): string => str_starts_with($each, $line) ? '✅ '.substr($each, strlen('• ')) : $each,
            explode("\n", $text),
        ));
    }

    /**
     * A shared post once its last site is back: the title becomes
     * "✅ web-01: all sites recovered · down 30 min".
     *
     * @param  string  $text  the post's text as it stands (MarkdownV2)
     */
    public function allRecovered(string $text, ?CarbonInterface $downAt): string
    {
        $state = $this->escape('all sites recovered'.($downAt === null ? '' : ' · down '.$this->ago($downAt)));
        $lines = explode("\n", $text);

        foreach ($lines as $i => $line) {
            if (preg_match('/^(?:🚨|⏰) \*(.+?): /u', $line, $match) === 1) {
                $lines[$i] = '✅ *'.$match[1].': '.$state.'*';

                return implode("\n", $lines);
            }
        }

        return '✅ *'.$state.'*'."\n".$text;
    }

    public function up(MonitoredSystem $site, float $responseTime, int $statusCode): string
    {
        $downFor = $this->downFor($site);
        $state = $site->is_online ? 'is back UP' : 'answers again';
        $lines = [
            '✅ *'.$this->escape($this->title($site->name, $state, $downFor === null ? null : 'down '.$downFor)).'*',
            $this->escape($site->url),
            '*Response:* '.$this->escape('HTTP '.$statusCode.' in '.round($responseTime).' ms'),
        ];

        if ($site->last_downtime_at) {
            $lines[] = '*Down:* '.$this->escape($this->span($site->last_downtime_at, now()));
        }

        if (! $site->is_online) {
            $lines[] = '_'.$this->escape('This signal recovered, but the system is still down: '.$site->overallStatusSummary().'.').'_';
        }

        $lines[] = $this->links([['Open in WatchTowerX', $this->siteUrl($site)]]);

        return implode("\n", $lines);
    }

    /**
     * Several sites on one server down at once, one line per site.
     *
     * @param  Collection<int, MonitoredSystem>  $down
     * @param  int  $stillUp  other sites on the server still responding
     */
    public function serverDown(Collection $down, int $stillUp, string $serverLabel, bool $isReminder): string
    {
        $state = $isReminder ? 'still DOWN' : 'DOWN';
        $what = $stillUp === 0
            ? $this->allOf($down->count()).' sites '.$state
            : $down->count().' sites '.$state.', '.$stillUp.' still up';
        $since = $this->earliestDowntime($down);

        $lines = [($isReminder ? '⏰' : '🚨').' *'.$this->escape($this->title($serverLabel.':', $what, $since === null ? null : $this->ago($since))).'*'];

        foreach ($down as $site) {
            $lines[] = '• '.$this->link($site->name, $this->siteUrl($site)).($site->last_error ? ' · '.$this->escape($site->last_error) : '');
        }

        if ($since !== null) {
            $lines[] = '*Down since:* '.$this->escape($this->time($since));
        }

        // One email per ISP, listing its sites here.
        $links = $down->first()?->server_id === null ? [] : [['Open '.$serverLabel, route('servers.show', $down->first()->server_id)]];
        foreach ($this->outageEmail->linksFor($down->loadMissing(['isp', 'server'])) as $ispLink) {
            $links[] = ['📧 Email '.$ispLink['isp']->name, $ispLink['url']];
        }

        return implode("\n", $links === [] ? $lines : [...$lines, $this->links($links)]);
    }

    /**
     * Several sites on one server back at once, one line per site.
     *
     * @param  Collection<int, MonitoredSystem>  $up
     * @param  array<int, array{response_time: float, status_code: int}>  $checks  site id => the successful check
     * @param  SupportCollection<int, string>  $stillDown  names of the server's other sites still down
     */
    public function serverUp(Collection $up, array $checks, SupportCollection $stillDown, string $serverLabel): string
    {
        $what = $stillDown->isEmpty()
            ? $this->allOf($up->count()).' sites back UP'
            : $up->count().' sites back UP, '.$stillDown->count().' still down';
        $since = $this->earliestDowntime($up);

        $lines = ['✅ *'.$this->escape($this->title($serverLabel.':', $what, $since === null ? null : 'down '.$this->ago($since))).'*'];

        foreach ($up as $site) {
            $check = $checks[$site->id] ?? null;
            $line = '• '.$this->link($site->name, $this->siteUrl($site));
            if ($check !== null) {
                $line .= ' · '.$this->escape('HTTP '.$check['status_code'].' in '.round($check['response_time']).' ms');
            }
            // HTTP recovered, but another signal (e.g. a silent beacon) may still be down.
            if (! $site->is_online) {
                $line .= ' · '.$this->escape('still '.$site->overallStatusSummary());
            }
            $lines[] = $line;
        }

        if ($stillDown->isNotEmpty()) {
            $lines[] = '*Still down:* '.$this->escape($stillDown->implode(', '));
        }

        if ($since !== null) {
            $lines[] = '*Down:* '.$this->escape($this->span($since, now()));
        }

        return implode("\n", [...$lines, ...$this->serverLink($up->first(), $serverLabel)]);
    }

    /** "both", "all 3". */
    private function allOf(int $count): string
    {
        return $count === 2 ? 'both' : 'all '.$count;
    }

    /**
     * When the earliest of these sites went down.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    private function earliestDowntime(Collection $sites): ?CarbonInterface
    {
        return $sites->pluck('last_downtime_at')->filter()->sort()->first();
    }

    /**
     * A link to the server's page, when the sites share an assigned server.
     *
     * @return list<string>
     */
    private function serverLink(?MonitoredSystem $site, string $serverLabel): array
    {
        return $site?->server_id === null ? [] : [$this->link('Open '.$serverLabel, route('servers.show', $site->server_id))];
    }

    /** "Customer portal is DOWN · 3 min". */
    private function title(string $name, string $state, ?string $suffix): string
    {
        return $name.' '.$state.($suffix === null ? '' : ' · '.$suffix);
    }

    /** Server and ISP on one line, each only when known; null when neither is. */
    private function whereLine(MonitoredSystem $site): ?string
    {
        $parts = array_filter([
            $site->server ? '*Server:* '.$this->escape($site->server->name) : null,
            $site->isp ? '*ISP:* '.$this->escape($site->isp->name) : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** How long the site has been down, or null when the start is unknown. */
    private function downFor(MonitoredSystem $site): ?string
    {
        if ($site->last_downtime_at === null) {
            return null;
        }

        return $this->ago($site->last_downtime_at);
    }

    /** How long ago, short: "3 min". */
    private function ago(CarbonInterface $at): string
    {
        return self::duration(max(0, (int) $at->diffInMinutes(now())));
    }

    /** "3 min", "2 h 5 min", "1 d 3 h". */
    public static function duration(int $minutes): string
    {
        if ($minutes < self::MINUTES_PER_HOUR) {
            return max(1, $minutes).' min';
        }

        if ($minutes < self::MINUTES_PER_DAY) {
            $rest = $minutes % self::MINUTES_PER_HOUR;

            return intdiv($minutes, self::MINUTES_PER_HOUR).' h'.($rest ? ' '.$rest.' min' : '');
        }

        $hours = intdiv($minutes % self::MINUTES_PER_DAY, self::MINUTES_PER_HOUR);

        return intdiv($minutes, self::MINUTES_PER_DAY).' d'.($hours ? ' '.$hours.' h' : '');
    }

    private function time(CarbonInterface $at): string
    {
        return TimezoneService::toAppTimezone($at->copy())->format(self::TIME_FORMAT);
    }

    /** "13 Dec 14:02 SAST → 14:32 SAST", the date again only when it changed. */
    private function span(CarbonInterface $from, CarbonInterface $to): string
    {
        $start = TimezoneService::toAppTimezone($from->copy());
        $end = TimezoneService::toAppTimezone($to->copy());

        return $start->format(self::TIME_FORMAT).' → '.$end->format($start->isSameDay($end) ? self::SAME_DAY_TIME_FORMAT : self::TIME_FORMAT);
    }

    private function siteUrl(MonitoredSystem $site): string
    {
        return route('monitored-sites.show', $site);
    }

    /**
     * "[Open in WatchTowerX](…) · [Ticket TKT-1](…)"; inside a link target only
     * ")" and "\" need escaping.
     *
     * @param  list<array{0: string, 1: string}>  $links  label and URL
     */
    private function links(array $links): string
    {
        return implode(' · ', array_map(fn (array $link): string => $this->link($link[0], $link[1]), $links));
    }

    private function link(string $label, string $url): string
    {
        return '['.$this->escape($label).']('.str_replace(['\\', ')'], ['\\\\', '\\)'], $url).')';
    }

    private function escape(?string $text): string
    {
        return $this->telegram->escapeMarkdownV2($text);
    }
}
