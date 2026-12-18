<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Single source of truth for every Spatie permission name. Seeders, data
 * migrations, policies and gates reference these cases instead of string
 * literals, so a permission can never be checked without also being defined.
 */
enum Permission: string
{
    case ViewDashboard = 'view dashboard';

    case CreateMonitoredSystems = 'create monitored systems';
    case DeleteMonitoredSystems = 'delete monitored systems';
    case ExportMonitoredSystems = 'export monitored systems';
    case ForceDeleteMonitoredSystems = 'force delete monitored systems';
    case RestoreMonitoredSystems = 'restore monitored systems';
    case ToggleMonitoredSystems = 'toggle monitored systems';
    case UpdateMonitoredSystems = 'update monitored systems';
    case ViewMonitoredSystems = 'view monitored systems';

    case RegenerateBeaconTokens = 'regenerate beacon tokens';

    // Actions on a site that once came with editing it.
    case ManageMaintenance = 'manage maintenance';
    case RunSiteChecks = 'run site checks';
    case NotifyIsps = 'notify isps';
    case ManageOutageTickets = 'manage outage tickets';
    case ManageCronJobs = 'manage cron jobs';

    case CreateIsps = 'create isps';
    case DeleteIsps = 'delete isps';
    case ExportIsps = 'export isps';
    case ToggleIsps = 'toggle isps';
    case UpdateIsps = 'update isps';
    case ViewIsps = 'view isps';

    case CreateServers = 'create servers';
    case DeleteServers = 'delete servers';
    case UpdateServers = 'update servers';
    case ViewServers = 'view servers';

    case CreateErrors = 'create errors';
    case DeleteErrors = 'delete errors';
    case UpdateErrors = 'update errors';
    case ViewErrors = 'view errors';

    case CreateAlerts = 'create alerts';
    case DeleteAlerts = 'delete alerts';
    case UpdateAlerts = 'update alerts';
    case ViewAlerts = 'view alerts';

    case ManageAlertContacts = 'manage alert contacts';
    case ViewAlertContacts = 'view alert contacts';

    case CreateScheduledTasks = 'create scheduled tasks';
    case DeleteScheduledTasks = 'delete scheduled tasks';
    case ExecuteScheduledTasks = 'execute scheduled tasks';
    case ToggleScheduledTasks = 'toggle scheduled tasks';
    case UpdateScheduledTasks = 'update scheduled tasks';
    case ViewScheduledTasks = 'view scheduled tasks';

    case CreateUsers = 'create users';
    case DeleteUsers = 'delete users';
    case ExportUsers = 'export users';
    case UpdateUsers = 'update users';
    case ViewUsers = 'view users';

    case CreateRoles = 'create roles';
    case DeleteRoles = 'delete roles';
    case ExportRoles = 'export roles';
    case ManageUserRoles = 'manage user roles';
    case UpdateRoles = 'update roles';
    case ViewRoles = 'view roles';

    case ManageRolePermissions = 'manage role permissions';

    case ViewTelegramActivity = 'view telegram activity';

    case ViewEmailProcessing = 'view email processing';

    case CreateEmailMailboxes = 'create email mailboxes';
    case DeleteEmailMailboxes = 'delete email mailboxes';
    case UpdateEmailMailboxes = 'update email mailboxes';
    case ViewEmailMailboxes = 'view email mailboxes';

    case CreateTelegramSettings = 'create telegram settings';
    case DeleteTelegramSettings = 'delete telegram settings';
    case ToggleTelegramSettings = 'toggle telegram settings';
    case UpdateTelegramSettings = 'update telegram settings';
    case ViewTelegramSettings = 'view telegram settings';

    case UpdateSystemSettings = 'update system settings';
    case ViewSystemSettings = 'view system settings';

    case ViewOpsBoard = 'view ops board';
    case ManageResolvTickets = 'manage resolv tickets';

    case ManageAlertSounds = 'manage alert sounds';

    case ViewRepos = 'view repos';

    case ViewSecurity = 'view security';
    case ViewSecurityAlerts = 'view security alerts';

    case ViewAuditLog = 'view audit log';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }
}
