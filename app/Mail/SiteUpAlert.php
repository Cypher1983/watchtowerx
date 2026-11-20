<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MonitoredSystem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SiteUpAlert extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public MonitoredSystem $site
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Site Recovery Alert: {$this->site->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.site-up-alert',
            with: [
                'site' => $this->site,
                'downtime_duration' => $this->site->last_downtime_at ?
                    $this->site->last_downtime_at->diffForHumans($this->site->last_checked_at, true) : 'Unknown',
                'average_response_time' => round($this->site->averageResponseTime(), 2),
            ]
        );
    }
}
