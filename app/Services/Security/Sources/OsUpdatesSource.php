<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Models\Server;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;
use App\Services\ServerSpecService;

/**
 * Pending OS updates and a pending reboot on each server, from the newest
 * report of its sites within the last week (BeaconX 9.3+, system.updates),
 * the same figures as the server page's OS updates card.
 */
final class OsUpdatesSource implements FindingSource
{
    public function __construct(private readonly ServerSpecService $specs) {}

    public function name(): string
    {
        return 'os_updates';
    }

    public function collect(): iterable
    {
        $servers = Server::query()->get()->keyBy('id');

        foreach ($this->specs->reportedOsUpdatesForServers($servers->keys()->all()) as $serverId => $updates) {
            $server = $servers[$serverId];
            $security = $updates['security'] ?? 0;
            $pending = $updates['pending'] ?? 0;
            $details = ['reported_by' => $updates['system'], 'checked_at' => $updates['checked_at'], 'reported_at' => $updates['reported_at']];

            if ($security > 0 || $pending > 0) {
                yield new FindingData(
                    subject: $server,
                    fingerprint: 'pending_updates',
                    severity: $security > 0 ? 'high' : 'low',
                    title: $security > 0
                        ? "{$security} security ".($security === 1 ? 'update is' : 'updates are').' waiting to be installed'
                        : "{$pending} OS ".($pending === 1 ? 'update is' : 'updates are').' waiting to be installed',
                    recommendation: $security > 0
                        ? 'Install the security updates (apt upgrade, or dnf upgrade --security), then reboot if asked.'
                        : 'Install the pending updates in the next maintenance window (apt upgrade, or dnf upgrade).',
                    details: ['pending' => $pending, 'security' => $security, ...$details],
                );
            }

            if ($updates['reboot_required'] === true) {
                yield new FindingData(
                    subject: $server,
                    fingerprint: 'reboot_required',
                    severity: 'medium',
                    title: 'A reboot is needed to finish installing updates',
                    recommendation: 'Reboot in a quiet window, so the patched kernel and libraries are the ones running.',
                    details: $details,
                );
            }
        }
    }
}
