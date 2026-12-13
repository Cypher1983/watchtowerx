<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\User;

/**
 * Records that someone is dealing with a system's current outage. The one
 * place every acknowledgement goes through: the site page's button and
 * Telegram's Acknowledge button.
 */
class OutageAcknowledgementService
{
    public function acknowledge(MonitoredSystem $system, User $user): void
    {
        $system->acknowledgeOutage($user);
    }
}
