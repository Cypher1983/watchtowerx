<?php

namespace App\Services\EmailHandlers;

use App\Services\TelegramService;
use DOMDocument;
use DOMXPath;

class SasolSLAWarningHandler
{
    public function handle($message, TelegramService $telegramService, $extractBodyPart): bool
    {
        $subject = $message->getSubject();
        $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        if (($fromEmail === 'zenzele@sasol.com') && stripos($subject, 'SLA Warning') !== false) {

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
                    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $text = strip_tags($text);
                    $text = preg_replace('/\s+/', ' ', $text);
                    return trim($text);
                };
                $ticketLoggedNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket logged')]/following-sibling::td[1]");
                if ($ticketLoggedNodes->length > 0) {
                    $ticketLogged = $cleanText($ticketLoggedNodes->item(0)->nodeValue);
                    if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                        $ticketLogged = 'N/A';
                    }
                } else {
                    $ticketLoggedMatch = [];
                    preg_match('/<td[^>]*>\s*Ticket Logged:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $ticketLoggedMatch);
                    $ticketLogged = isset($ticketLoggedMatch[1]) ? $cleanText($ticketLoggedMatch[1]) : 'N/A';
                    if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                        $ticketLogged = 'N/A';
                    }
                }
                $createdNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'created')]/following-sibling::td[1]");
                if ($createdNodes->length > 0) {
                    // Use saveHTML to get the full HTML of the node, not just nodeValue
                    $node = $createdNodes->item(0);
                    $html = '';
                    if ($node) {
                        $doc2 = new \DOMDocument();
                        foreach ($node->childNodes as $child) {
                            $doc2->appendChild($doc2->importNode($child, true));
                        }
                        $html = $doc2->saveHTML();
                    }
                    $created = $cleanText($html ?: $node->nodeValue);
                } else {
                    $createdMatch = [];
                    preg_match('/<td[^>]*>\s*Created[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $createdMatch);
                    $created = isset($createdMatch[1]) ? $cleanText($createdMatch[1]) : 'N/A';
                }
                $summaryNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary')]/following-sibling::td[1]");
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
                    preg_match('/<td[^>]*>\s*Summary[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $summaryMatch);
                    $summary = isset($summaryMatch[1]) ? $cleanText($summaryMatch[1]) : 'N/A';
                }
                $descriptionNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'description')]/following-sibling::td[1]");
                if ($descriptionNodes->length > 0) {
                    // Use saveHTML to get the full HTML of the node, not just nodeValue
                    $node = $descriptionNodes->item(0);
                    $html = '';
                    if ($node) {
                        $doc2 = new \DOMDocument();
                        foreach ($node->childNodes as $child) {
                            $doc2->appendChild($doc2->importNode($child, true));
                        }
                        $html = $doc2->saveHTML();
                    }
                    $description = $cleanText($html ?: $node->nodeValue);
                } else {
                    $descriptionMatch = [];
                    preg_match('/<td[^>]*>\s*Description[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $descriptionMatch);
                    $description = isset($descriptionMatch[1]) ? $cleanText($descriptionMatch[1]) : 'N/A';
                }
                $statusNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'status:')]/following-sibling::td[1]");
                if ($statusNodes->length > 0) {
                    $status = $cleanText($statusNodes->item(0)->nodeValue);
                } else {
                    $statusMatch = [];
                    preg_match('/<td[^>]*>\s*Status:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Last additional comments|Work notes):|$)/is', $content, $statusMatch);
                    $status = isset($statusMatch[1]) ? $cleanText($statusMatch[1]) : 'N/A';
                }
                $statusNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'status:')]/following-sibling::td[1]");
                if ($statusNodes->length > 0) {
                    $status = $cleanText($statusNodes->item(0)->nodeValue);
                } else {
                    $statusMatch = [];
                    preg_match('/<td[^>]*>\s*Status:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Last additional comments|Work notes):|$)/is', $content, $statusMatch);
                    $status = isset($statusMatch[1]) ? $cleanText($statusMatch[1]) : 'N/A';
                }
                $escalationsNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'escalations:')]/following-sibling::td[1]");
                if ($escalationsNodes->length > 0) {
                    $escalations = $cleanText($escalationsNodes->item(0)->nodeValue);
                } else {
                    $escalationsMatch = [];
                    preg_match('/<td[^>]*>\s*Escalations:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Last additional comments|Work notes):|$)/is', $content, $escalationsMatch);
                    $escalations = isset($escalationsMatch[1]) ? $cleanText($escalationsMatch[1]) : 'N/A';
                }
                $expediteNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'expedite:')]/following-sibling::td[1]");
                if ($expediteNodes->length > 0) {
                    $expedite = $cleanText($expediteNodes->item(0)->nodeValue);
                } else {
                    $expediteMatch = [];
                    preg_match('/<td[^>]*>\s*Expedite:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Last additional comments|Work notes):|$)/is', $content, $expediteMatch);
                    $expedite = isset($expediteMatch[1]) ? $cleanText($expediteMatch[1]) : 'N/A';
                }
            }
            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedTicketLogged = $telegramService->escapeMarkdownV2($ticketLogged);
            $escapedSummary = $telegramService->escapeMarkdownV2($summary);
            $escapedDescription = substr($telegramService->escapeMarkdownV2($description), 0, 4000);
            $escapedCreated = $telegramService->escapeMarkdownV2($created);
            $escapedStatus = $telegramService->escapeMarkdownV2($status);
            $escapedEscalations = $telegramService->escapeMarkdownV2($escalations);
            $escapedExpedite = $telegramService->escapeMarkdownV2($expedite);

            $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Ticket Logged:* {$escapedTicketLogged}\n"
                . "*Created:* {$escapedCreated}\n"
                . "*Summary:* {$escapedSummary}\n"
                . "*Description:* {$escapedDescription}\n"
                . "*Status:* {$escapedStatus}\n"
                . "*Escalations:* {$escapedEscalations}\n"
                . "*Expedite:* {$escapedExpedite}\n";

            // $message->setFlag('Seen');
            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);

            return true;
        }
        return false;
    }
}
