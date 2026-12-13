<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Carbon\CarbonInterface;

/**
 * The Telegram text of a site's down and up alerts: a first line that says it
 * all ("Customer portal is DOWN · 3 min"), then a few short lines with exact
 * times and links. MarkdownV2; every dynamic value is escaped.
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

        $minutes = max(0, (int) $site->last_downtime_at->diffInMinutes(now()));

        return self::duration($minutes);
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
        $parts = [];
        foreach ($links as [$label, $url]) {
            $parts[] = '['.$this->escape($label).']('.str_replace(['\\', ')'], ['\\\\', '\\)'], $url).')';
        }

        return implode(' · ', $parts);
    }

    private function escape(?string $text): string
    {
        return $this->telegram->escapeMarkdownV2($text);
    }
}
