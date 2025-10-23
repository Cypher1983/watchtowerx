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
        if (($fromEmail === 'jaco.ferreira@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'zenzele@sasol.com') &&
            stripos($subject, 'SLA Warning') !== false
        ) {
            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $taskIdMatch = [];
            $summaryMatch = [];
            $descMatch = [];
            $linkMatch = [];
            preg_match('/Task ID:\s*(\d+)/i', $body, $taskIdMatch);
            preg_match('/Summary:\s*(.+)/i', $body, $summaryMatch);
            preg_match('/Description:\s*([\s\S]*?)(?:\n\S+:|$)/i', $body, $descMatch);
            preg_match('/https?:\/\/\S+/i', $body, $linkMatch);

            $taskId = $taskIdMatch[1] ?? 'N/A';
            $summary = $summaryMatch[1] ?? 'N/A';
            $description = $descMatch[1] ?? 'N/A';
            $link = $linkMatch[0] ?? 'N/A';

            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedTaskId = $telegramService->escapeMarkdownV2($taskId);
            $escapedSummary = $telegramService->escapeMarkdownV2($summary);
            $escapedDescription = $telegramService->escapeMarkdownV2($description);
            $escapedLink = $telegramService->escapeMarkdownV2($link);

            $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Task ID:* {$escapedTaskId}\n"
                . "*Summary:* {$escapedSummary}\n"
                . "*Description:* {$escapedDescription}\n"
                . "*Link:* {$escapedLink}\n";

            // $message->setFlag('Seen');

            $botToken = config('app.telegram_support_bot_token');
            $chatId = config('app.telegram_support_chat_id');
            $telegramService->sendMessage($botToken, $chatId, $messageText);

            return true;
        }
        return false;
    }
}
