<?php

namespace App\Services\EmailHandlers;

use App\Services\TelegramService;
use DOMDocument;
use DOMXPath;

class SasolNewTicketAssignedHandler
{
    public function handle($message, TelegramService $telegramService, $extractBodyPart): bool
    {
        $subject = $message->getSubject();
        $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'zenzele@sasol.com') &&
            stripos($subject, 'Action Required | New Ticket Assigned') !== false
        ) {
            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $parsedBody = \App\Helpers\EmailBodyHelper::extractBodyPart($body);
            $isHtml = $parsedBody['isHtml'];
            $content = $parsedBody['content'];
            $ticketLogged = $summary = $description = 'N/A';
            if ($isHtml) {
                $doc = new DOMDocument();
                @$doc->loadHTML('<?xml encoding="UTF-8">' . $content);
                $xpath = new DOMXPath($doc);
                $cleanText = function ($text) {
                    return trim(preg_replace('/\s+/', ' ', strip_tags($text)));
                };
                $ticketLoggedNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket logged')]/following-sibling::td[1]");
                if ($ticketLoggedNodes->length > 0) {
                    $ticketLogged = $cleanText($ticketLoggedNodes->item(0)->nodeValue);
                    if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                        $ticketLogged = 'N/A';
                    }
                } else {
                    $ticketLoggedMatch = [];
                    preg_match('/<td[^>]*>\s*Ticket logged:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $ticketLoggedMatch);
                    $ticketLogged = isset($ticketLoggedMatch[1]) ? $cleanText($ticketLoggedMatch[1]) : 'N/A';
                    if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                        $ticketLogged = 'N/A';
                    }
                }
                $summaryNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary:')]/following-sibling::td[1]");
                if ($summaryNodes->length > 0) {
                    $summary = $cleanText($summaryNodes->item(0)->nodeValue);
                } else {
                    $summaryMatch = [];
                    preg_match('/<td[^>]*>\s*Summary:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $summaryMatch);
                    $summary = isset($summaryMatch[1]) ? $cleanText($summaryMatch[1]) : 'N/A';
                }
                $descriptionNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'description:')]/following-sibling::td[1]");
                if ($descriptionNodes->length > 0) {
                    $description = $cleanText($descriptionNodes->item(0)->nodeValue);
                } else {
                    $descMatch = [];
                    preg_match('/<td[^>]*>\s*Description:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Status|Last additional comments|Work notes):|$)/is', $content, $descMatch);
                    $description = isset($descMatch[1]) ? $cleanText($descMatch[1]) : 'N/A';
                }
            }
            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedTicketLogged = $telegramService->escapeMarkdownV2($ticketLogged);
            $escapedSummary = $telegramService->escapeMarkdownV2($summary);
            $escapedDescription = substr($telegramService->escapeMarkdownV2($description), 0, 4000);
            $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Ticket Logged:* {$escapedTicketLogged}\n"
                . "*Summary:* {$escapedSummary}\n"
                . "*Description:* {$escapedDescription}\n";
            // $message->setFlag('Seen');
            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);
            return true;
        }
        return false;
    }
}
