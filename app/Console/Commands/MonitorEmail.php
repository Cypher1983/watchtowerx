<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Webklex\IMAP\Facades\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use DOMDocument;
use DOMXPath;

class MonitorEmail extends Command
{
    protected $signature = 'email:monitor';
    protected $description = 'Check mailbox for new tasks and send to Telegram group';

    public function handle()
    {
        // Example: get sender email and name
        // You can access the sender using $message->getFrom()
        // It returns an Address object or array of Address objects

        // ... rest of your code
        $client = Client::account('default'); // from config/imap.php
        $client->connect();

        $folder = $client->getFolder('INBOX');

            $messages = $folder->query()->unseen()->get();

            foreach ($messages as $message) {
                $subject = $message->getSubject();
                $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
                

                
                // Sasol - Action Required | Request approval
                if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'zenzele@sasol.com') && 
                    stripos($subject, 'Action Required | Request approval') !== false) {
                        $body = $message->getTextBody() ?: $message->getHTMLBody();
                    // extract fields (basic regex – adjust to your email format)
                    preg_match('/Task ID:\s*(\d+)/i', $body, $taskIdMatch);
                    preg_match('/Summary:\s*(.+)/i', $body, $summaryMatch);
                    preg_match('/Description:\s*([\s\S]*?)(?:\n\S+:|$)/i', $body, $descMatch);
                    preg_match('/https?:\/\/\S+/i', $body, $linkMatch);

                    $taskId = $taskIdMatch[1] ?? 'N/A';
                    $summary = $summaryMatch[1] ?? 'N/A';
                    $description = $descMatch[1] ?? 'N/A';
                    $link = $linkMatch[0] ?? 'N/A';

                    // Escape ONLY the variables, not the formatting
                    $escapedSubject = preg_replace('/([_*\[\]()~`>#+\-=|{}.!])/', '\\\\$1', $subject);
                    $escapedTaskId = preg_replace('/([_*\[\]()~`>#+\-=|{}.!])/', '\\\\$1', $taskId);
                    $escapedSummary = preg_replace('/([_*\[\]()~`>#+\-=|{}.!])/', '\\\\$1', $summary);
                    $escapedDescription = preg_replace('/([_*\[\]()~`>#+\-=|{}.!])/', '\\\\$1', $description);
                    $escapedLink = preg_replace('/([_*\[\]()~`>#+\-=|{}.!])/', '\\\\$1', $link);

                    // Build message with escaped variables
                    $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                        . "*{$escapedSubject}*\n"
                        . "*Task ID:* {$escapedTaskId}\n"
                        . "*Summary:* {$escapedSummary}\n"
                        . "*Description:* {$escapedDescription}\n"
                        . "*Link:* {$escapedLink}\n";

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_chat_id'),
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
                
                // Sasol - Action Required | New Ticket Assigned
                if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'zenzele@sasol.com') && 
                    stripos($subject, 'Action Required | New Ticket Assigned') !== false) {
                    $body = $message->getTextBody() ?: $message->getHTMLBody();
                    
                    // Log processing start
                    // Log::info("Processing email from: $fromEmail with subject: $subject");
                    // Log::info("Raw body snippet (first 1000 chars): " . substr($body, 0, 1000));

                    // Step 1: Extract HTML or text part
                    $parsedBody = $this->extractBodyPart($body);
                    $isHtml = $parsedBody['isHtml'];
                    $content = $parsedBody['content'];

                    // Debug: Save raw and processed body
                    // file_put_contents('email_body_raw.txt', $body);
                    // file_put_contents('email_body_processed.' . ($isHtml ? 'html' : 'txt'), $content);

                    // Step 2: Initialize fields
                    $ticketLogged = $summary = $description = 'N/A';

                    if ($isHtml) {
                        // Step 3: Parse HTML with DOMDocument
                        $doc = new DOMDocument();
                        @$doc->loadHTML('<?xml encoding="UTF-8">' . $content);
                        $xpath = new DOMXPath($doc);

                        // Helper function to clean extracted text
                        $cleanText = function($text) {
                            return trim(preg_replace('/\s+/', ' ', strip_tags($text)));
                        };

                        // Extract Ticket Logged
                        $ticketLoggedNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'ticket logged')]/following-sibling::td[1]");
                        if ($ticketLoggedNodes->length > 0) {
                            $ticketLogged = $cleanText($ticketLoggedNodes->item(0)->nodeValue);
                            if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                                $ticketLogged = 'N/A';
                            }
                            // Log::info("Ticket Logged Extracted (XPath): $ticketLogged");
                        } else {
                            // Log::info("Ticket Logged XPath failed, trying HTML regex fallback");
                            preg_match('/<td[^>]*>\s*Ticket logged:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $ticketLoggedMatch);
                            $ticketLogged = isset($ticketLoggedMatch[1]) ? $cleanText($ticketLoggedMatch[1]) : 'N/A';
                            if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                                $ticketLogged = 'N/A';
                            }
                            // Log::info("Ticket Logged Extracted (HTML Regex): $ticketLogged");
                        }

                        // Extract Summary
                        $summaryNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'summary:')]/following-sibling::td[1]");
                        if ($summaryNodes->length > 0) {
                            $summary = $cleanText($summaryNodes->item(0)->nodeValue);
                            // Log::info("Summary Extracted (XPath): $summary");
                        } else {
                            // Log::info("Summary XPath failed, trying HTML regex fallback");
                            preg_match('/<td[^>]*>\s*Summary:[^<]*<\/td>\s*<td[^>]*>\s*([\s\S]*?)\s*(?:<\/td>|$)/is', $content, $summaryMatch);
                            $summary = isset($summaryMatch[1]) ? $cleanText($summaryMatch[1]) : 'N/A';
                            // Log::info("Summary Extracted (HTML Regex): $summary");
                        }

                        // Extract Description
                        $descriptionNodes = $xpath->query("//td[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), 'description:')]/following-sibling::td[1]");
                        if ($descriptionNodes->length > 0) {
                            $description = $cleanText($descriptionNodes->item(0)->nodeValue);
                            // Log::info("Description Extracted (XPath): $description");
                        } else {
                            // Log::info("Description XPath failed, trying HTML regex fallback");
                            preg_match('/<td[^>]*>\s*Description:[^<]*<\/td>\s*<td[^>]*>([\s\S]*?)(?=<td[^>]*>\s*(?:Status|Last additional comments|Work notes):|$)/is', $content, $descMatch);
                            $description = isset($descMatch[1]) ? $cleanText($descMatch[1]) : 'N/A';
                            // Log::info("Description Extracted (HTML Regex): $description");
                        }
                    } else {
                        // Step 4: Handle plain-text email
                        // Log::info("Processing as plain text");
                        // // Extract Ticket Logged (handle multi-line and ::)
                        // preg_match('/Ticket logged:*\s*([\s\S]*?)(?=\n\s*(?:User’s Tel No|Summary|Description|Created|Escalated|Expedited|Status|$))/i', $content, $ticketLoggedMatch);
                        // $ticketLogged = isset($ticketLoggedMatch[1]) ? trim(preg_replace('/\s+/', ' ', $ticketLoggedMatch[1])) : 'N/A';
                        // if (empty($ticketLogged) || $ticketLogged === ':' || $ticketLogged === '::') {
                        //     $ticketLogged = 'N/A';
                        // }
                        // Log::info("Ticket Logged Extracted (Text Regex): $ticketLogged");

                        // // Extract Summary
                        // preg_match('/Summary:\s*([^\n]*)/i', $content, $summaryMatch);
                        // $summary = isset($summaryMatch[1]) ? trim($summaryMatch[1]) : 'N/A';
                        // Log::info("Summary Extracted (Text Regex): $summary");

                        // // Extract Description
                        // preg_match('/Description:\s*([\s\S]*?)(?=\n\s*(?:Status|Last additional comments|Work notes):|$)/i', $content, $descMatch);
                        // $description = isset($descMatch[1]) ? trim(preg_replace('/\s+/', ' ', $descMatch[1])) : 'N/A';
                        // Log::info("Description Extracted (Text Regex): $description");
                    }

                    // Escape variables for MarkdownV2
                    $escapedSubject = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $subject);
                    $escapedTicketLogged = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $ticketLogged);
                    $escapedSummary = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $summary);
                    $escapedDescription = substr(preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $description), 0, 4000);

                    // Build message
                    $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                        . "*{$escapedSubject}*\n"
                        . "*Ticket Logged:* {$escapedTicketLogged}\n"
                        . "*Summary:* {$escapedSummary}\n"
                        . "*Description:* {$escapedDescription}\n";

                    // Log prepared message
                    // Log::info("Prepared message: " . $messageText);

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_chat_id'),
                        'text' => $messageText,
                        'parse_mode' => 'MarkdownV2',
                    ]);

                    if ($response->failed()) {
                        Log::error("Telegram error: ".$response->body());
                    } else {
                        Log::info("Message sent to Telegram!");
                    }

                    // Mark email as seen
                    $message->setFlag('Seen');
                }

                // Consulteaze Support - New Ticket Opened
                if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'support@consulteaze.com') && 
                    stripos($subject, 'New Ticket Opened') !== false) {
                    $body = $message->getTextBody() ?: $message->getHTMLBody();
                    $parsedBody = $this->extractBodyPart($body);
                    $isHtml = $parsedBody['isHtml'];
                    $content = $parsedBody['content'];

                    if ($isHtml || $message->hasHTMLBody()) {
                        // Parse HTML
                        $doc = new DOMDocument();
                        libxml_use_internal_errors(true);
                        $doc->loadHTML('<?xml encoding="UTF-8">' . $body);
                        libxml_clear_errors();
                        $xpath = new DOMXPath($doc);

                        // Extract message from <p> tags
                        $paragraphs = $xpath->query('//p');
                        foreach ($paragraphs as $p) {
                            $text = trim($p->textContent);
                            if (preg_match('/A request for support has been created and assigned\s+#\d+\.\s+Please follow-up as soon as possible/i', $text, $match)) {
                                $ticketMessage = $match[0];
                                break;
                            }
                        }

                        // Extract button URL
                        preg_match('/Open Ticket Now:\s*(https?:\/\/[^\s]+)/i', $content, $urlMatch);
                        $buttonUrl = isset($urlMatch[1]) ? trim($urlMatch[1]) : 'N/A';
                    } else {
                        // Handle plain text
                        Log::info("Processing as plain text for New Ticket Opened");
                        preg_match('/Consulteaze Support:[\s\S]*?request for support[^\n]*\n([\s\S]*?)(?=\n\s*(?:Open Ticket Now|Thanks|$))/i', $content, $messageMatch);
                        $ticketMessage = isset($messageMatch[1]) ? trim(preg_replace('/\s+/', ' ', $messageMatch[1])) : 'N/A';
                        preg_match('/Open Ticket Now:\s*(https?:\/\/[^\s]+)/i', $content, $urlMatch);
                        $buttonUrl = isset($urlMatch[1]) ? trim($urlMatch[1]) : 'N/A';
                    }

                    // Escape variables
                    $escapedSubject = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $subject);
                    $escapedMessage = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $ticketMessage);
                    $escapedLink = preg_replace('/([_*[\]()~`>#+\-=|{}.!])/', '\\\\$1', $buttonUrl);

                    // Build message for New Ticket Opened emails
                    $messageText = "*New Support Ticket* ⛏️\n\n"
                        . "*{$escapedSubject}*\n"
                        . "*Message:* {$escapedMessage}\n"
                        . "*Ticket URL:* {$escapedLink}\n";

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_chat_id'),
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
            }

                $this->info("Processed ".count($messages)." new messages.");
    }

    private function extractBodyPart($body)
    {
        // Normalize line endings
        $body = str_replace(["\r\n", "\r"], "\n", $body);

        // Check if body is a MIME message
        if (preg_match('/Content-Type:.*?boundary=["\']?([^\s"\']+)["\']?/is', $body, $boundaryMatch)) {
            $boundary = $boundaryMatch[1];
            $parts = preg_split('/--' . preg_quote($boundary, '/') . '(?!--)/', $body, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $part) {
                // Try HTML part
                if (preg_match('/Content-Type: text\/html.*?charset=[\'"]?([^\s\'"]+)[\'"]?([\s\S]*)/is', $part, $htmlMatch)) {
                    $content = trim($htmlMatch[2]);
                    if (stripos($part, 'Content-Transfer-Encoding: base64') !== false) {
                        $content = base64_decode($content);
                    } elseif (stripos($part, 'Content-Transfer-Encoding: quoted-printable') !== false) {
                        $content = quoted_printable_decode($content);
                    }
                    $content = mb_convert_encoding($content, 'HTML-ENTITIES', $htmlMatch[1] ?: 'UTF-8');
                    if (!preg_match('/<html\b/i', $content)) {
                        $content = '<html><body>' . $content . '</body></html>';
                    }
                    Log::info("Extracted HTML part (first 1000 chars): " . substr($content, 0, 1000));
                    return ['isHtml' => true, 'content' => $content];
                }
                // Try plain text part
                if (preg_match('/Content-Type: text\/plain.*?charset=[\'"]?([^\s\'"]+)[\'"]?([\s\S]*)/is', $part, $textMatch)) {
                    $content = trim($textMatch[2]);
                    if (stripos($part, 'Content-Transfer-Encoding: base64') !== false) {
                        $content = base64_decode($content);
                    } elseif (stripos($part, 'Content-Transfer-Encoding: quoted-printable') !== false) {
                        $content = quoted_printable_decode($content);
                    }
                    $content = mb_convert_encoding($content, 'UTF-8', $textMatch[1] ?: 'UTF-8');
                    Log::info("Extracted plain text part (first 1000 chars): " . substr($content, 0, 1000));
                    return ['isHtml' => false, 'content' => $content];
                }
            }
        }

        // Assume raw body is HTML or text
        $isHtml = preg_match('/<html\b|<body\b|<td\b/i', $body) > 0;
        $content = mb_convert_encoding($body, $isHtml ? 'HTML-ENTITIES' : 'UTF-8', mb_detect_encoding($body) ?: 'UTF-8');
        if ($isHtml && !preg_match('/<html\b/i', $content)) {
            $content = '<html><body>' . $content . '</body></html>';
        }
        Log::info("Using raw body as " . ($isHtml ? 'HTML' : 'text') . " (first 1000 chars): " . substr($content, 0, 1000));
        return ['isHtml' => $isHtml, 'content' => $content];
    }
}
