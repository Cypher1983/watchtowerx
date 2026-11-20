<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MonitoredSystem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResourceThresholdAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, array{server: MonitoredSystem, crossings: array<int, array{label: string, value: float, threshold: int}>}> $servers
     */
    public function __construct(
        public array $servers,
    ) {}

    public function envelope(): Envelope
    {
        $count = count($this->servers);
        $subject = $count === 1
            ? "Resource Usage Alert: {$this->servers[0]['server']->name}"
            : "Resource Usage Alert: {$count} Servers";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.resource-threshold-alert',
            with: ['servers' => $this->servers],
        );
    }
}
