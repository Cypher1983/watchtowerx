<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\IspNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the ISP the outage it was emailed about is over: plain text, as a
 * reply to the outage email (In-Reply-To and References name it), so it lands
 * in the same thread and ticket.
 */
class IspOutageRecoveryEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public IspNotification $notification,
        public string $body,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Re: '.$this->notification->subject,
        );
    }

    public function headers(): Headers
    {
        $id = (string) $this->notification->message_id;

        return new Headers(
            references: [$id],
            text: ['In-Reply-To' => '<'.$id.'>'],
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.isp-outage-email',
            with: ['body' => $this->body],
        );
    }
}
