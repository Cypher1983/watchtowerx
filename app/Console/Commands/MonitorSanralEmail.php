<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Webklex\IMAP\Facades\Client;
use App\Services\TelegramService;
use App\Services\EmailProcessedService;

class MonitorSanralEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:monitor-sanral-email';
    protected $description = 'Check sanraltipoffs@qyt.co.za mailbox for new emails and send to Telegram group';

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

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $client = Client::account('sanral'); // from config/imap.php
        $client->connect();

        $folder = $client->getFolder('INBOX');

            $messages = $folder->query()->unseen()->get();

            foreach ($messages as $message) {
                $subject = $message->getSubject();
                $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
                $fromName = $message->getFrom()[0]->personal ?: $fromEmail;

                // Use TelegramService for proper escaping
                $escapedSubject = $this->telegramService->escapeMarkdownV2($subject);
                $escapedFromName = $this->telegramService->escapeMarkdownV2($fromName);

                // Build message for New Email Received emails
                $messageText = "*New Email Received*\n\n"
                    . "*{$escapedSubject}*\n"
                    . "*From:* {$escapedFromName}\n";

                // Send to Telegram using TelegramService
                $botToken = config('app.telegram_sanral_bot_token');
                $chatId = config('app.telegram_sanral_chat_id');
                
                $result = $this->telegramService->sendMessage($botToken, $chatId, $messageText);

                // if ($result['success']) {
                //     $this->info("Message sent to Telegram!");
                // } else {
                //     $this->error("Telegram error: " . $result['error']);
                // }
                    // mark as seen so we don't reprocess
                    $message->setFlag('Seen');
                
            }

            // Record email processing statistics
            if (count($messages) > 0) {
                $this->emailProcessedService->recordEmailProcessed(count($messages));
            }

            $this->info("Processed ".count($messages)." new messages.");
    }
}
