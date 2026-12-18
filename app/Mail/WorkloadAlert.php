<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MonitoredSystem;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkloadAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $problems  What needs attention, in words
     * @param  list<string>  $recovered  What is fine again, in words
     */
    public function __construct(
        public MonitoredSystem $server,
        public array $problems,
        public array $recovered,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->problems === []
            ? "Queue and Database Recovered: {$this->server->name}"
            : "Queue and Database Alert: {$this->server->name}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.workload-alert',
            with: [
                'server' => $this->server,
                'problems' => $this->problems,
                'recovered' => $this->recovered,
            ],
        );
    }
}
