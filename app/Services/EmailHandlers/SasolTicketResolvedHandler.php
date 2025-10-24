<?php

namespace App\Services\EmailHandlers;

use App\Services\TelegramService;
use DOMDocument;
use DOMXPath;

class SasolTicketResolvedHandler
{
    public function handle($message, TelegramService $telegramService, $extractBodyPart): bool
    {
        $subject = $message->getSubject();
        $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        if (($fromEmail === 'zenzele@sasol.com') && (stripos($subject, 'Ticket Number') !== false && stripos($subject, 'has been Resolved') !== false)
        ) {
            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $parsedBody = \App\Helpers\EmailBodyHelper::extractBodyPart($body);
            $isHtml = $parsedBody['isHtml'];
            $content = $parsedBody['content'];
            $ticketCreated = $status = $summary = $description = 'N/A';

            if ($isHtml) {
                $doc = new DOMDocument();
                @$doc->loadHTML('<?xml encoding="UTF-8">' . $content);
                $xpath = new DOMXPath($doc);

                $cleanText = function ($text) {
                    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $text = strip_tags($text);
                    $text = preg_replace('/\s+/', ' ', $text);
                    return trim($text);
                };

                $ticketCreatedNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket created')]/following-sibling::td[1]");
                if ($ticketCreatedNodes->length > 0) {
                    $ticketCreated = $cleanText($ticketCreatedNodes->item(0)->nodeValue);
                    if (empty($ticketCreated) || $ticketCreated === ':' || $ticketCreated === '::') {
                        $ticketCreated = 'N/A';
                    }
                } else {
                    $ticketCreatedMatch = [];
                    preg_match('/<td[^>]*>\s*Ticket Created:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $ticketCreatedMatch);
                    $ticketCreated = isset($ticketCreatedMatch[1]) ? $cleanText($ticketCreatedMatch[1]) : 'N/A';
                    if (empty($ticketCreated) || $ticketCreated === ':' || $ticketCreated === '::') {
                        $ticketCreated = 'N/A';
                    }
                }

                $summaryNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary and description')]/following-sibling::td[1]");
                if ($summaryNodes->length > 0) {
                    // Use saveHTML to get the full HTML of the node, not just nodeValue
                    $node = $summaryNodes->item(0);
                    $html = '';
                    if ($node) {
                        $doc2 = new \DOMDocument();
                        foreach ($node->childNodes as $child) {
                            $doc2->appendChild($doc2->importNode($child, true));
                        }
                        $html = $doc2->saveHTML();
                    }
                    $summary = $cleanText($html ?: $node->nodeValue);
                } else {
                    $summaryMatch = [];
                    preg_match('/<td[^>]*>\s*Summary and Description[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $summaryMatch);
                    $summary = isset($summaryMatch[1]) ? $cleanText($summaryMatch[1]) : 'N/A';
                }

                $statusNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'status:')]/following-sibling::td[1]");
                if ($statusNodes->length > 0) {
                    $status = $cleanText($statusNodes->item(0)->nodeValue);
                } else {
                    $statusMatch = [];
                    preg_match('/<td[^>]*>\s*Status:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Last additional comments|Work notes):|$)/is', $content, $statusMatch);
                    $status = isset($statusMatch[1]) ? $cleanText($statusMatch[1]) : 'N/A';
                }
            }

            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedTicketCreated = $telegramService->escapeMarkdownV2($ticketCreated);
            $escapedSummary = substr($telegramService->escapeMarkdownV2($summary), 0, 4000);
            $escapedStatus = $telegramService->escapeMarkdownV2($status);

            $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Ticket Created:* {$escapedTicketCreated}\n"
                . "*Summary:* {$escapedSummary}\n"
                . "*Status:* {$escapedStatus}\n";

            $message->setFlag('Seen');
            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);

            return true;
        }
        return false;
    }
}
