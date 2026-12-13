<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\Resolv\ResolvOutageService;

/**
 * Records that someone is dealing with a system's current outage. The one
 * place every acknowledgement goes through: the site page's button and
 * Telegram's Acknowledge button.
 */
class OutageAcknowledgementService
{
    public function __construct(private readonly ResolvOutageService $resolvOutages) {}

    public function acknowledge(MonitoredSystem $system, User $user): void
    {
        // The same person pressing it again changes nothing worth telling Resolv.
        $repeat = $system->isOutageAcknowledged() && $system->outage_acknowledged_by === $user->id;

        $system->acknowledgeOutage($user);

        if (! $repeat) {
            $this->resolvOutages->outageAcknowledged($system, $user);
        }
    }
}
