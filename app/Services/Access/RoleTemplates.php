<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Permission as P;

/**
 * Starting points for a new role: the Create page fills the permission grid
 * from one, and the person can change it before saving. Saving still goes
 * through grantPermissions, so a template never grants more than its user holds.
 */
class RoleTemplates
{
    /** Read-only access to the monitoring pages. */
    private const VIEWER = [
        P::ViewDashboard,
        P::ViewMonitoredSystems, P::ExportMonitoredSystems,
        P::ViewIsps, P::ExportIsps,
        P::ViewServers,
        P::ViewErrors,
        P::ViewAlerts,
        P::ViewAlertContacts,
        P::ViewOpsBoard,
        P::ViewScheduledTasks,
        P::ViewTelegramActivity,
    ];

    /** Day-to-day running, without changing how sites are set up. */
    private const OPERATOR_EXTRA = [
        P::ToggleMonitoredSystems,
        P::RunSiteChecks,
        P::ManageMaintenance,
        P::NotifyIsps,
        P::ManageOutageTickets,
        P::UpdateServers,
        P::UpdateErrors,
        P::UpdateAlerts,
        P::ToggleScheduledTasks,
        P::ExecuteScheduledTasks,
    ];

    /**
     * @return list<array{key: string, label: string, description: string, permissions: list<string>}>
     */
    public function all(): array
    {
        return [
            [
                'key' => 'viewer',
                'label' => 'Viewer',
                'description' => 'Sees sites, servers, ISPs, alerts and the Ops Board; changes nothing.',
                'permissions' => $this->names(self::VIEWER),
            ],
            [
                'key' => 'operator',
                'label' => 'Operator',
                'description' => 'A viewer who can also acknowledge outages, run checks, mute alerts, email ISPs, open outage tickets, pause checks and run scheduled tasks, without changing site settings.',
                'permissions' => $this->names([...self::VIEWER, ...self::OPERATOR_EXTRA]),
            ],
        ];
    }

    /**
     * @param  list<P>  $permissions
     * @return list<string>
     */
    private function names(array $permissions): array
    {
        return array_map(fn (P $permission): string => $permission->value, $permissions);
    }
}
