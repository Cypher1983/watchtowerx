<?php

declare(strict_types=1);

namespace App\Mail;

use App\Services\Digest\DailyDigestMessage;
use App\Services\Digest\DailyDigestService;
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The daily digest by email, for those who asked for it under Profile › Daily
 * digest: the same news as the Telegram digest, every line listed.
 *
 * @phpstan-import-type Digest from DailyDigestService
 */
class DailyDigest extends Mailable
{
    use Queueable, SerializesModels;

    private const DATE_FORMAT = 'D j M';

    /**
     * @param  Digest  $digest
     */
    public function __construct(
        public array $digest,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Daily digest: '.$this->headline(),
        );
    }

    public function content(): Content
    {
        $to = $this->digest['to'];

        return new Content(
            view: 'emails.daily-digest',
            with: [
                'date' => TimezoneService::toAppTimezone($to->copy())->format(self::DATE_FORMAT),
                'headline' => $this->headline(),
                'sites' => $this->digest['sites'],
                'down' => array_map(fn (array $site) => [
                    'name' => $site['name'],
                    'url' => route('monitored-sites.show', $site['id']),
                    'detail' => trim(($site['since'] !== null ? 'down '.SiteAlertMessage::duration((int) $site['since']->diffInMinutes($to)).' · ' : '')
                        .($site['acknowledged_by'] !== null ? 'acknowledged by '.$site['acknowledged_by'] : 'not acknowledged')),
                ], $this->digest['down']),
                'outages' => array_map(fn (array $site) => [
                    'name' => $site['name'],
                    'url' => route('monitored-sites.show', $site['id']),
                    'detail' => $site['count'] === 1 ? '1 outage' : "{$site['count']} outages",
                ], $this->digest['outages']),
                'expiring' => array_map(fn (array $item) => [
                    'name' => $item['name'],
                    'url' => route('monitored-sites.show', $item['id']),
                    'detail' => ($item['kind'] === 'ssl' ? 'Certificate ' : 'Domain ').DailyDigestMessage::expiresWhen($item['days']),
                ], $this->digest['expiring']),
                'cron' => array_map(fn (array $job) => [
                    'name' => $job['system'],
                    'url' => route('monitored-sites.show', $job['system_id']),
                    'detail' => "{$job['name']} {$job['problem']}",
                ], $this->digest['cron']),
                'security' => array_map(fn (array $item) => [
                    'name' => $item['subject'],
                    'url' => $item['url'],
                    'detail' => ucfirst($item['severity']).': '.$item['title'],
                ], $this->digest['security']['new']),
                'securityOpen' => DailyDigestMessage::securityCounts($this->digest['security']['critical'], $this->digest['security']['high']),
                'dashboardUrl' => route('dashboard'),
            ],
        );
    }

    /** "2 down now, 5 outages in 24 h", or "all quiet". */
    private function headline(): string
    {
        $parts = array_filter([
            count($this->digest['down']) > 0 ? count($this->digest['down']).' down now' : null,
            $this->digest['outage_total'] > 0 ? $this->digest['outage_total'].' '.($this->digest['outage_total'] === 1 ? 'outage' : 'outages').' in 24 h' : null,
            count($this->digest['expiring']) > 0 ? count($this->digest['expiring']).' expiring soon' : null,
            count($this->digest['cron']) > 0 ? count($this->digest['cron']).' cron '.(count($this->digest['cron']) === 1 ? 'job' : 'jobs').' needing attention' : null,
            $this->securityHeadline(),
        ]);

        return $parts === [] ? 'all quiet' : implode(', ', $parts);
    }

    /** "2 security findings open", counting the open high and critical ones. */
    private function securityHeadline(): ?string
    {
        $open = $this->digest['security']['critical'] + $this->digest['security']['high'];

        return $open > 0 ? $open.' security '.($open === 1 ? 'finding' : 'findings').' open' : null;
    }
}
