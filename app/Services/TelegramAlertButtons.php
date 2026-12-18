<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Support\Str;

/**
 * The buttons under a site's down alert, and what a pressed button's data
 * means: Acknowledge and Mute, and Email <ISP> when the site's ISP is set to
 * ask in Telegram and WatchTowerX may send ISP emails. Buttons only go out on a channel whose webhook is connected: on any
 * other, a press would spin and do nothing.
 */
class TelegramAlertButtons
{
    public const ACKNOWLEDGE = 'ack';

    public const MUTE = 'mute';

    public const ISP_EMAIL = 'isp';

    /** Longest ISP name on its button. */
    private const ISP_NAME_LENGTH = 30;

    /** How long "Mute 1 h" opens a maintenance window for. */
    public const MUTE_MINUTES = 60;

    private const SEPARATOR = ':';

    public function __construct(
        private readonly IspOutageEmailService $outageEmail,
    ) {}

    /**
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}|null
     */
    public function forSite(MonitoredSystem $site, ?string $configName): ?array
    {
        if ($configName === null || ! $this->listens($configName)) {
            return null;
        }

        $rows = [[
            ['text' => '👀 Acknowledge', 'callback_data' => self::ACKNOWLEDGE.self::SEPARATOR.$site->id],
            ['text' => '🔕 Mute 1 h', 'callback_data' => self::MUTE.self::SEPARATOR.$site->id],
        ]];

        if ($this->asksAboutIsp($site)) {
            $rows[] = [['text' => '📧 Email '.Str::limit($site->isp->name, self::ISP_NAME_LENGTH), 'callback_data' => self::ISP_EMAIL.self::SEPARATOR.$site->id]];
        }

        return ['inline_keyboard' => $rows];
    }

    /**
     * @return array{action: string, system_id: int}|null null for data these buttons never send
     */
    public function parse(string $data): ?array
    {
        if (! preg_match('/^('.self::ACKNOWLEDGE.'|'.self::MUTE.'|'.self::ISP_EMAIL.')'.self::SEPARATOR.'([1-9]\d{0,18})$/', $data, $m)) {
            return null;
        }

        return ['action' => $m[1], 'system_id' => (int) $m[2]];
    }

    private function asksAboutIsp(MonitoredSystem $site): bool
    {
        return $site->isp?->outage_email_policy === Isp::EMAIL_POLICY_ASK
            && is_feature_enabled('isp_email_sending')
            && $this->outageEmail->previewFor($site) !== null;
    }

    private function listens(string $configName): bool
    {
        return TelegramConfig::active()
            ->where('name', $configName)
            ->whereNotNull('webhook_connected_at')
            ->exists();
    }
}
