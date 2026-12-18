<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\Permission;

/**
 * Plain-language help for the role permission grid: what each area covers,
 * and what the permissions whose name doesn't say it all let a person do.
 * Each text follows the policy or gate that checks the permission.
 */
class PermissionCatalog
{
    /** Keyed by the area: a permission's name after its action ("view isps" → "isps"). */
    public const AREAS = [
        'dashboard' => 'The main dashboard with the fleet summary.',
        'monitored systems' => 'Sites: their pages, settings, checks and history.',
        'isps' => 'Internet service providers, their contacts and the outage emails sent to them.',
        'servers' => 'Servers and the sites that run on them.',
        'errors' => 'Errors recorded against sites.',
        'alerts' => 'Alerts raised by checks and agents.',
        'alert contacts' => 'The people alerts are emailed to.',
        'scheduled tasks' => 'Background jobs run on a schedule, such as checks, digests and syncs.',
        'users' => 'People who can sign in.',
        'roles' => 'Roles and the permissions they carry.',
        'telegram activity' => 'The log of every Telegram message sent.',
        'email processing' => 'Incoming email the mailboxes picked up and what was done with it.',
        'email mailboxes' => 'Mailboxes read for alerts, and their rules.',
        'telegram settings' => 'Telegram channels and bots.',
        'system settings' => 'Settings: features, alert switches, thresholds and integrations.',
        'ops board' => 'The Ops Board and its TV mode, with Resolv tickets.',
        'repos' => 'GitHub repositories linked to sites.',
        'security' => 'Security findings across sites and servers.',
        'security alerts' => 'Dependabot and code scanning alerts on the Repos pages.',
        'audit log' => 'Who changed what, and the History tabs on role and user pages.',
    ];

    /** Permissions that need more than their name. */
    public const PERMISSIONS = [
        Permission::ToggleMonitoredSystems->value => 'Pause and resume monitoring of a site.',
        Permission::RestoreMonitoredSystems->value => 'Bring back a deleted site.',
        Permission::ForceDeleteMonitoredSystems->value => 'Delete a site for good; only a site with no monitoring history can be.',
        Permission::RegenerateBeaconTokens->value => 'Issue a new BeaconX token for a site; the old one stops working.',
        Permission::ManageMaintenance->value => 'Mute a site\'s alerts: recurring maintenance windows, the deploy maintenance API and Telegram\'s Mute button.',
        Permission::RunSiteChecks->value => 'Run a site\'s HTTP check now.',
        Permission::NotifyIsps->value => 'Send a site\'s outage email to its ISP, from the site page or Telegram.',
        Permission::ManageOutageTickets->value => 'Open a Resolv ticket for an outage that has none, and retry a failed ticket step.',
        Permission::ManageCronJobs->value => 'Change a cron job\'s name, owner, limits and mute.',
        Permission::ToggleIsps->value => 'Mark an ISP active or inactive.',
        Permission::UpdateAlerts->value => 'Acknowledge outages, on the site page and from Telegram.',
        Permission::ManageAlertContacts->value => 'Add, change and remove alert contacts.',
        Permission::ExecuteScheduledTasks->value => 'Run a scheduled task now.',
        Permission::ToggleScheduledTasks->value => 'Pause and resume a scheduled task.',
        Permission::ManageUserRoles->value => 'Give people roles and take them away, never their own.',
        Permission::ManageRolePermissions->value => 'Change what a role may do, granting only permissions you hold.',
        Permission::ToggleTelegramSettings->value => 'Turn a Telegram channel on or off.',
        Permission::ManageResolvTickets->value => 'Assign, change the status and priority of Resolv tickets from WatchTowerX.',
        Permission::ManageAlertSounds->value => 'Upload the sounds played for alerts, choose one per event, and switch sounds on or off.',
        Permission::ViewSecurityAlerts->value => 'See Dependabot and code scanning alert details on the Repos pages.',
    ];

    /**
     * @return array{areas: array<string, string>, permissions: array<string, string>}
     */
    public function forPage(): array
    {
        return ['areas' => self::AREAS, 'permissions' => self::PERMISSIONS];
    }
}
