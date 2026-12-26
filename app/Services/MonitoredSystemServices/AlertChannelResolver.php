<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Enums\TelegramAlertType;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\TelegramAlertRouter;

/**
 * Which Telegram channel a system's alerts go to: the system's own channel when it
 * names an active one, else the alert type's channel, in its environment or in
 * every one (Settings > Telegram), else
 * its environment's channel (Settings > Alerts by environment), else the
 * monitoring alerts channel. Whether the type is off is AlertPolicy's to say.
 */
class AlertChannelResolver
{
    public function __construct(
        private readonly AlertPolicy $policy,
        private readonly TelegramAlertRouter $router,
    ) {}

    /** The channel's config name, or null when no channel is set and active. */
    public function nameFor(MonitoredSystem $system, TelegramAlertType $type): ?string
    {
        $own = $system->telegramConfig;

        if ($own !== null && $own->is_active) {
            return $own->name;
        }

        $typeChannel = $this->router->chosenChannel($type, $this->policy->environmentOf($system));

        if ($typeChannel !== null) {
            return $typeChannel;
        }

        $environmentId = $this->policy->telegramConfigIdFor($system);
        $environmentChannel = $environmentId === null ? null : TelegramConfig::active()->whereKey($environmentId)->value('name');

        return $environmentChannel ?? $this->router->monitoringChannel();
    }
}
