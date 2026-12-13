<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pages someone on call about an outage nobody has acknowledged.
 */
class SiteEscalationAlert extends Mailable
{
    use Queueable, SerializesModels;

    private const DATE_FORMAT = 'Y-m-d H:i';

    public function __construct(
        public MonitoredSystem $site,
        public int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Unacknowledged outage: {$this->site->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.site-escalation-alert',
            with: [
                'site' => $this->site,
                'minutes' => $this->minutes,
                'downSince' => $this->site->last_downtime_at
                    ? (string) TimezoneService::toAppTimezone($this->site->last_downtime_at->copy(), self::DATE_FORMAT)
                    : 'Unknown',
                'siteUrl' => route('monitored-sites.show', $this->site->id),
            ],
        );
    }
}
