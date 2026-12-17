<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\IspNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The outage email to an ISP, plain text, exactly as recorded and previewed:
 * the subject and body stored on its isp_notifications row.
 */
class IspOutageEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public IspNotification $notification,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->notification->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.isp-outage-email',
            with: ['body' => (string) $this->notification->body],
        );
    }
}
