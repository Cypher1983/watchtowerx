<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Webklex\IMAP\Facades\Client;
use Illuminate\Support\Facades\Log;
use App\Services\TelegramService;
use App\Services\EmailProcessedService;
use DOMDocument;
use DOMXPath;

class MonitorRASupportEmail extends Command
{
    protected $signature = 'email:monitor-ra-support-email';
    protected $description = 'Check rasupport@consulteaze.com mailbox for new emails and send to Telegram group';

    /**
     * The Telegram service instance.
     */
    protected TelegramService $telegramService;

    /**
     * The EmailProcessed service instance.
     */
    protected EmailProcessedService $emailProcessedService;

    /**
     * Create a new command instance.
     */
    public function __construct(TelegramService $telegramService, EmailProcessedService $emailProcessedService)
    {
        parent::__construct();
        $this->telegramService = $telegramService;
        $this->emailProcessedService = $emailProcessedService;
    }

    public function handle()
    {
        $client = Client::account('rasupport'); // from config/imap.php
        $client->connect();
        $folder = $client->getFolder('INBOX');
        $messages = $folder->query()->unseen()->get();

        // Import handlers
        $handlers = [
            new \App\Services\EmailHandlers\SasolRequestApprovalHandler(),
            new \App\Services\EmailHandlers\SasolNewTicketAssignedHandler(),
            new \App\Services\EmailHandlers\ConsulteazeNewTicketOpenedHandler(),
            new \App\Services\EmailHandlers\SasolSLAWarningHandler(),
            new \App\Services\EmailHandlers\SasolTicketResolvedHandler(),
            new \App\Services\EmailHandlers\SasolPriorityUpgradedHandler(),
        ];

        // Default extractBodyPart closure
        $extractBodyPart = function ($message) {
            // Prefer HTML body, fallback to text
            return $message->getHTMLBody() ?: $message->getTextBody();
        };

        $handledCount = 0;
        foreach ($messages as $message) {
            foreach ($handlers as $handler) {
                $result = $handler->handle(
                    $message,
                    $this->telegramService,
                    $extractBodyPart
                );
                if ($result) {
                    $handledCount++;
                    break; // Stop after first match
                }
            }
            // $message->setFlag('Seen'); // Always mark as seen after processing
        }

        // Record email processing statistics
        if (count($messages) > 0) {
            $this->emailProcessedService->recordEmailProcessed(count($messages));
        }

        $this->info("Processed " . $handledCount . " new messages. " . count($messages) . " total messages checked.");
        return $handledCount > 0;
    }
}
