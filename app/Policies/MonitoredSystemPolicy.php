<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MonitoredSystem;
use App\Models\User;

class MonitoredSystemPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewMonitoredSystems);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ViewMonitoredSystems);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateMonitoredSystems);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::UpdateMonitoredSystems);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::DeleteMonitoredSystems);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::RestoreMonitoredSystems);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ForceDeleteMonitoredSystems);
    }

    /**
     * Determine whether the user can toggle the active status.
     */
    public function toggleActive(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ToggleMonitoredSystems);
    }

    /**
     * Rotating the token immediately cuts off the deployed BeaconX agent, so it is
     * gated separately from ordinary edits.
     */
    public function regenerateApiToken(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::RegenerateBeaconTokens);
    }

    public function export(User $user): bool
    {
        return $this->allows($user, Permission::ExportMonitoredSystems);
    }

    /**
     * Acknowledging an outage is handling an alert, so it follows the alerts
     * permission (as AlertPolicy::acknowledge does), not site editing.
     */
    public function acknowledgeOutage(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::UpdateAlerts);
    }

    /**
     * Running an HTTP check on demand records a result like a scheduled check,
     * so it needs its own permission, not just the right to see the site.
     */
    public function runCheck(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::RunSiteChecks);
    }

    /**
     * Muting a site's alerts: recurring maintenance schedules, the deploy
     * maintenance API and Telegram's Mute button. The one-off window on Edit
     * site stays with editing the site.
     */
    public function manageMaintenance(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ManageMaintenance);
    }

    /** Sending the site's outage email to its ISP, from the site page or Telegram. */
    public function notifyIsp(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::NotifyIsps);
    }

    /** Opening a Resolv ticket for an outage that has none, and retrying a failed step. */
    public function manageOutageTicket(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ManageOutageTickets);
    }

    /** A cron job's settings: friendly name, owner, limits, mute. */
    public function manageCronJobs(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $this->allows($user, Permission::ManageCronJobs);
    }
}
