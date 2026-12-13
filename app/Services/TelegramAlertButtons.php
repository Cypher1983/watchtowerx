<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;

/**
 * The buttons under a site's down alert, and what a pressed button's data
 * means. Buttons only go out on a channel whose webhook is connected: on any
 * other, a press would spin and do nothing.
 */
class TelegramAlertButtons
{
    public const ACKNOWLEDGE = 'ack';

    public const MUTE = 'mute';

    /** How long "Mute 1 h" opens a maintenance window for. */
    public const MUTE_MINUTES = 60;

    private const SEPARATOR = ':';

    /**
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}|null
     */
    public function forSite(MonitoredSystem $site, ?string $configName): ?array
    {
        if ($configName === null || ! $this->listens($configName)) {
            return null;
        }

        return ['inline_keyboard' => [[
            ['text' => '👀 Acknowledge', 'callback_data' => self::ACKNOWLEDGE.self::SEPARATOR.$site->id],
            ['text' => '🔕 Mute 1 h', 'callback_data' => self::MUTE.self::SEPARATOR.$site->id],
        ]]];
    }

    /**
     * @return array{action: string, system_id: int}|null null for data these buttons never send
     */
    public function parse(string $data): ?array
    {
        if (! preg_match('/^('.self::ACKNOWLEDGE.'|'.self::MUTE.')'.self::SEPARATOR.'([1-9]\d{0,18})$/', $data, $m)) {
            return null;
        }

        return ['action' => $m[1], 'system_id' => (int) $m[2]];
    }

    private function listens(string $configName): bool
    {
        return TelegramConfig::active()
            ->where('name', $configName)
            ->whereNotNull('webhook_connected_at')
            ->exists();
    }
}
