<?php

namespace App\Services\EmailHandlers;

use App\Services\TelegramService;
use Illuminate\Support\Facades\Log;
use DOMDocument;
use DOMXPath;

class ConsulteazeNewTicketOpenedHandler
{
    public function handle($message, TelegramService $telegramService, $extractBodyPart): bool
    {
        $subject = $message->getSubject();
        $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'support@consulteaze.com') &&
            stripos($subject, 'New Ticket Opened') !== false
        ) {
            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $parsedBody = \App\Helpers\EmailBodyHelper::extractBodyPart($body);
            $isHtml = $parsedBody['isHtml'];
            $content = $parsedBody['content'];
            $ticketMessage = 'N/A';
            $buttonUrl = 'N/A';
            if ($isHtml) {
                $doc = new DOMDocument();
                libxml_use_internal_errors(true);
                $doc->loadHTML('<?xml encoding="UTF-8">' . $body);
                libxml_clear_errors();
                $xpath = new DOMXPath($doc);
                $paragraphs = $xpath->query('//p');
                foreach ($paragraphs as $p) {
                    $text = trim($p->textContent);
                    $match = [];
                    if (preg_match('/A request for support has been created and assigned\s+#\d+\.\s+Please follow-up as soon as possible/i', $text, $match)) {
                        $ticketMessage = $match[0];
                        break;
                    }
                }
                $urlMatch = [];
                preg_match('/Open Ticket Now:\s*(https?:\/\/[^\s]+)/i', $content, $urlMatch);
                $buttonUrl = isset($urlMatch[1]) ? trim($urlMatch[1]) : 'N/A';
            } else {
                Log::info("Processing as plain text for New Ticket Opened");
                $messageMatch = [];
                preg_match('/Consulteaze Support:[\s\S]*?request for support[^\n]*\n([\s\S]*?)(?=\n\s*(?:Open Ticket Now|Thanks|$))/i', $content, $messageMatch);
                $ticketMessage = isset($messageMatch[1]) ? trim(preg_replace('/\s+/', ' ', $messageMatch[1])) : 'N/A';
                $urlMatch = [];
                preg_match('/Open Ticket Now:\s*(https?:\/\/[^\s]+)/i', $content, $urlMatch);
                $buttonUrl = isset($urlMatch[1]) ? trim($urlMatch[1]) : 'N/A';
            }
            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedMessage = $telegramService->escapeMarkdownV2($ticketMessage);
            $escapedLink = $telegramService->escapeMarkdownV2($buttonUrl);
            $messageText = "*New Support Ticket*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Message:* {$escapedMessage}\n"
                . "*Ticket URL:* {$escapedLink}\n";
            // $message->setFlag('Seen');
            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);
            return true;
        }
        return false;
    }
}
