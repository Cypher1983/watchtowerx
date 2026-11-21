<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;

/**
 * Which Telegram channel a system's alerts go to: the system's own channel when it
 * names an active one, else the monitoring alerts channel chosen in Settings.
 */
class AlertChannelResolver
{
    /** The channel's config name, or null when neither channel is set and active. */
    public function nameFor(MonitoredSystem $system): ?string
    {
        $own = $system->telegramConfig;

        if ($own !== null && $own->is_active) {
            return $own->name;
        }

        $defaultId = ConfigService::get('monitoring_telegram_config_id');

        if ($defaultId === null) {
            return null;
        }

        return TelegramConfig::active()->whereKey($defaultId)->value('name');
    }
}
