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
        if (($fromEmail === 'zenzele@sasol.com') && (stripos($subject, 'Ticket Number') !== false && stripos($subject, 'has been Resolved') !== false)
        ) {
            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $taskIdMatch = [];
            $summaryMatch = [];
            $descMatch = [];
            $statusMatch = [];
            preg_match('/Task Created:\s*(\d+)/i', $body, $taskIdMatch);
            preg_match('/Summary and Description:\s*(.+)/i', $body, $summaryMatch);
            preg_match('/Status:\/\/\S+/i', $body, $statusMatch);

            $taskId = $taskIdMatch[1] ?? 'N/A';
            $summary = $summaryMatch[1] ?? 'N/A';
            $status = $statusMatch[0] ?? 'N/A';

            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedTaskId = $telegramService->escapeMarkdownV2($taskId);
            $escapedSummary = $telegramService->escapeMarkdownV2($summary);
            $escapedStatus = $telegramService->escapeMarkdownV2($status);

            $messageText = "*Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Task Created:* {$escapedTaskId}\n"
                . "*Summary and Description:* {$escapedSummary}\n"
                . "*Status:* {$escapedStatus}\n";

            // $message->setFlag('Seen');

            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);

            return true;
        }
        return false;
    }
}
