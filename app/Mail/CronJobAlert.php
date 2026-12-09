<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MonitoredSystem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CronJobAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{name: string, description: string}>  $problems
     * @param  list<string>  $recovered  Job names
     */
    public function __construct(
        public MonitoredSystem $server,
        public array $problems,
        public array $recovered,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->problems === []
            ? "Cron Jobs Recovered: {$this->server->name}"
            : "Cron Job Alert: {$this->server->name}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cron-job-alert',
            with: [
                'server' => $this->server,
                'problems' => $this->problems,
                'recovered' => $this->recovered,
            ],
        );
    }
}
