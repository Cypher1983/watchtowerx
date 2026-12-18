<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\MonitoredSystemServices\MaintenanceWindowService;
use App\Services\MonitoredSystemServices\OutageAcknowledgementService;
use App\Services\SystemServices\TelegramConfigService;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Support\Facades\Gate;

/**
 * Acts on a pressed alert button. Telegram says who pressed it; that person
 * acts as the WatchTowerX user who linked that Telegram account, with that
 * user's permissions. What happened is answered on the button and, when
 * something changed, posted as a reply to the alert so the chat sees who.
 */
class TelegramCallbackHandler
{
    private const TIME_FORMAT = 'H:i T';

    public function __construct(
        private readonly TelegramService $telegram,
        private readonly TelegramAlertButtons $buttons,
        private readonly MaintenanceWindowService $maintenance,
        private readonly OutageAcknowledgementService $acknowledgements,
        private readonly IspOutageEmailService $outageEmail,
    ) {}

    /**
     * @param  array<string, mixed>  $callback  the update's callback_query
     */
    public function handle(string $configName, array $callback): void
    {
        $callbackId = $callback['id'] ?? null;
        $botToken = TelegramConfigService::getToken($configName);

        if (! is_string($callbackId) || empty($botToken)) {
            return;
        }

        $answer = fn (string $text, bool $alert = false) => $this->telegram->answerCallbackQuery($botToken, $callbackId, $text, $alert);
        $button = is_string($callback['data'] ?? null) ? $this->buttons->parse($callback['data']) : null;

        if ($button === null) {
            $answer('This button no longer does anything.');

            return;
        }

        $user = $this->userFor($callback['from']['id'] ?? null);

        if ($user === null) {
            $answer('Link your Telegram account from your WatchTowerX profile first.', true);

            return;
        }

        $system = MonitoredSystem::find($button['system_id']);

        if ($system === null) {
            $answer('That site is no longer monitored.');

            return;
        }

        $result = match ($button['action']) {
            TelegramAlertButtons::ACKNOWLEDGE => $this->acknowledge($system, $user),
            TelegramAlertButtons::ISP_EMAIL => $this->emailIsp($system, $user),
            default => $this->mute($system, $user),
        };

        $answer($result['answer'], $result['reply'] === null);

        if ($result['reply'] !== null) {
            $this->replyInChat($botToken, $configName, $callback['message'] ?? null, $result['reply']);
        }
    }

    /**
     * @return array{answer: string, reply: ?string}
     */
    private function acknowledge(MonitoredSystem $system, User $user): array
    {
        if (! Gate::forUser($user)->allows('acknowledgeOutage', $system)) {
            return ['answer' => 'You may not acknowledge outages.', 'reply' => null];
        }

        if ($system->is_online !== false) {
            return ['answer' => "{$system->name} is not down any more.", 'reply' => null];
        }

        if ($system->isOutageAcknowledged()) {
            $by = $system->outageAcknowledgedBy->name ?? 'someone';

            return ['answer' => "Already acknowledged by {$by}.", 'reply' => null];
        }

        $this->acknowledgements->acknowledge($system, $user);

        return [
            'answer' => 'Acknowledged.',
            'reply' => '👀 '.$this->bold($system->name).$this->escape(' acknowledged by ').$this->bold($user->name),
        ];
    }

    /**
     * @return array{answer: string, reply: ?string}
     */
    private function mute(MonitoredSystem $system, User $user): array
    {
        if (! Gate::forUser($user)->allows('manageMaintenance', $system)) {
            return ['answer' => 'You may not mute this site.', 'reply' => null];
        }

        $this->maintenance->start($system, TelegramAlertButtons::MUTE_MINUTES, false);
        $until = TimezoneService::toAppTimezone($system->maintenance_ends_at->copy())->format(self::TIME_FORMAT);

        return [
            'answer' => "Alerts muted until {$until}.",
            'reply' => '🔕 '.$this->escape('Alerts for ').$this->bold($system->name)
                .$this->escape(" muted until {$until} by ").$this->bold($user->name),
        ];
    }

    /**
     * Sends the outage email to the site's ISP as this user: once per outage,
     * however often the button is pressed.
     *
     * @return array{answer: string, reply: ?string}
     */
    private function emailIsp(MonitoredSystem $system, User $user): array
    {
        if (! Gate::forUser($user)->allows('notifyIsp', $system)) {
            return ['answer' => "You may not email this site's ISP.", 'reply' => null];
        }

        if ($system->is_online !== false) {
            return ['answer' => "{$system->name} is not down any more.", 'reply' => null];
        }

        if (! is_feature_enabled('isp_email_sending')) {
            return ['answer' => 'Sending ISP outage emails is switched off in Settings.', 'reply' => null];
        }

        $system->loadMissing(['isp', 'server']);
        $notification = $this->outageEmail->queueSend($system, $user);

        if ($notification === null) {
            return ['answer' => "The site's ISP has no email address.", 'reply' => null];
        }

        if (! $notification->wasRecentlyCreated) {
            return ['answer' => 'The ISP was already emailed about this outage.', 'reply' => null];
        }

        return [
            'answer' => "Emailing {$system->isp->name}.",
            'reply' => '📧 '.$this->bold($system->isp->name).$this->escape(' emailed about ').$this->bold($system->name)
                .$this->escape(' by ').$this->bold($user->name),
        ];
    }

    private function userFor(mixed $telegramUserId): ?User
    {
        return is_int($telegramUserId)
            ? User::active()->where('telegram_user_id', $telegramUserId)->first()
            : null;
    }

    private function replyInChat(string $botToken, string $configName, mixed $message, string $text): void
    {
        $chatId = is_array($message) ? ($message['chat']['id'] ?? null) : null;
        $messageId = is_array($message) ? ($message['message_id'] ?? null) : null;

        if (! is_int($chatId)) {
            return;
        }

        $this->telegram->sendMessage($botToken, (string) $chatId, $text, 'MarkdownV2', true, $configName, null, is_int($messageId) ? $messageId : null);
    }

    private function bold(string $text): string
    {
        return '*'.$this->escape($text).'*';
    }

    private function escape(string $text): string
    {
        return $this->telegram->escapeMarkdownV2($text);
    }
}
