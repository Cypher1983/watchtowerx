<?php

namespace App\Mail;

use App\Models\MonitoredSystem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SiteDownAlert extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public MonitoredSystem $site
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "🚨 Site Down Alert: {$this->site->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.site-down-alert',
            with: [
                'site' => $this->site,
                'downtime' => $this->site->last_downtime_at ? 
                    $this->site->last_downtime_at->diffForHumans() : 'Unknown',
            ]
        );
    }
}