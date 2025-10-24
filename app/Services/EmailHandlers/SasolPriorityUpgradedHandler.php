<?php

namespace App\Services\EmailHandlers;

use App\Services\TelegramService;
use DOMDocument;
use DOMXPath;

class SasolPriorityUpgradedHandler
{
    public function handle($message, TelegramService $telegramService, $extractBodyPart): bool
    {
        $subject = $message->getSubject();
        $fromEmail = $message->getFrom()[0]->mailbox . '@' . $message->getFrom()[0]->host;
        if (($fromEmail === 'zenzele@sasol.com' || $fromEmail === 'Jaco.Ferreira@sasol.com' || $fromEmail === 'jaco.ferreira@sasol.com') && stripos($subject, 'Priority Upgraded') !== false) {

            $body = $message->getTextBody() ?: $message->getHTMLBody();
            $createdMatch = [];
            $summaryMatch = [];
            $descMatch = [];
            $statusMatch = [];
            preg_match('/Created:\s*(\d+)/i', $body, $createdMatch);
            preg_match('/Summary:\s*(.+)/i', $body, $summaryMatch);
            preg_match('/Description:\s*([\s\S]*?)(?:\n\S+:|$)/i', $body, $descMatch);
            preg_match('/Status:\s*(.+)/i', $body, $statusMatch);

            $created = $createdMatch[1] ?? 'N/A';
            $summary = $summaryMatch[1] ?? 'N/A';
            $description = $descMatch[1] ?? 'N/A';
            $status = $statusMatch[1] ?? 'N/A';

            $escapedSubject = $telegramService->escapeMarkdownV2($subject);
            $escapedCreated = $telegramService->escapeMarkdownV2($created);
            $escapedSummary = $telegramService->escapeMarkdownV2($summary);
            $escapedDescription = $telegramService->escapeMarkdownV2($description);
            $escapedStatus = $telegramService->escapeMarkdownV2($status);

            $messageText = "⛏️ *Hard Barrier and Resource Allocation*\n\n"
                . "*{$escapedSubject}*\n"
                . "*Created:* {$escapedCreated}\n"
                . "*Summary:* {$escapedSummary}\n"
                . "*Description:* {$escapedDescription}\n"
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
