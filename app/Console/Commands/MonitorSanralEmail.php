<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Webklex\IMAP\Facades\Client;
use Illuminate\Support\Facades\Http;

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

                    $escapedSubject = str_replace(['_', '*', '[', ']', '(', ')', '~', '`', '>', '#', '+', '-', '=', '|', '{', '}', '.', '!'], ['\_', '\*', '\[', '\]', '\(', '\)', '\~', '\`', '\>', '\#', '\+', '\-', '\=', '\|', '\{', '\}', '\.', '\!'], $subject);
                    $escapedFromName = str_replace(['_', '*', '[', ']', '(', ')', '~', '`', '>', '#', '+', '-', '=', '|', '{', '}', '.', '!'], ['\_', '\*', '\[', '\]', '\(', '\)', '\~', '\`', '\>', '\#', '\+', '\-', '\=', '\|', '\{', '\}', '\.', '\!'], $fromName);

                    // Build message for New Email Received emails
                    $messageText = "*New Email Received*\n\n"
                        . "*{$escapedSubject}*\n"
                        . "*From:* {$escapedFromName}\n";

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_sanral_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_sanral_chat_id'),
                        'text' => $messageText, // No additional escaping needed
                        'parse_mode' => 'MarkdownV2',
                    ]);

                    if ($response->failed()) {
                        $this->error("Telegram error: ".$response->body());
                    } else {
                        $this->info("Message sent to Telegram!");
                    }
                    // mark as seen so we don’t reprocess
                    $message->setFlag('Seen');
                
            }

                $this->info("Processed ".count($messages)." new messages.");
    }
}
