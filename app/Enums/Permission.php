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
    case ManageMonitoredSystems = 'manage monitored systems';
    case RestoreMonitoredSystems = 'restore monitored systems';
    case ToggleMonitoredSystems = 'toggle monitored systems';
    case UpdateMonitoredSystems = 'update monitored systems';
    case ViewMonitoredSystems = 'view monitored systems';

    case RegenerateBeaconTokens = 'regenerate beacon tokens';

    case CreateIsps = 'create isps';
    case DeleteIsps = 'delete isps';
    case ExportIsps = 'export isps';
    case ToggleIsps = 'toggle isps';
    case UpdateIsps = 'update isps';
    case ViewIsps = 'view isps';

    case CreateErrors = 'create errors';
    case DeleteErrors = 'delete errors';
    case ExportErrors = 'export errors';
    case ManageErrors = 'manage errors';
    case UpdateErrors = 'update errors';
    case ViewErrors = 'view errors';

    case CreateAlerts = 'create alerts';
    case DeleteAlerts = 'delete alerts';
    case ExportAlerts = 'export alerts';
    case ManageAlerts = 'manage alerts';
    case UpdateAlerts = 'update alerts';
    case ViewAlerts = 'view alerts';

    case ManageAlertContacts = 'manage alert contacts';
    case ViewAlertContacts = 'view alert contacts';

    case CreateScheduledTasks = 'create scheduled tasks';
    case DeleteScheduledTasks = 'delete scheduled tasks';
    case ExecuteScheduledTasks = 'execute scheduled tasks';
    case ExportScheduledTasks = 'export scheduled tasks';
    case ManageScheduledTasks = 'manage scheduled tasks';
    case ToggleScheduledTasks = 'toggle scheduled tasks';
    case UpdateScheduledTasks = 'update scheduled tasks';
    case ViewScheduledTasks = 'view scheduled tasks';

    case CreateUsers = 'create users';
    case DeleteUsers = 'delete users';
    case ExportUsers = 'export users';
    case ManageUsers = 'manage users';
    case UpdateUsers = 'update users';
    case ViewUsers = 'view users';

    case CreateRoles = 'create roles';
    case DeleteRoles = 'delete roles';
    case ExportRoles = 'export roles';
    case ManageRoles = 'manage roles';
    case ManageUserRoles = 'manage user roles';
    case UpdateRoles = 'update roles';
    case ViewRoles = 'view roles';

    case ManageRolePermissions = 'manage role permissions';

    case ExportTelegramActivity = 'export telegram activity';
    case ViewTelegramActivity = 'view telegram activity';

    case ExportEmailProcessing = 'export email processing';
    case ViewEmailProcessing = 'view email processing';

    case CreateEmailMailboxes = 'create email mailboxes';
    case DeleteEmailMailboxes = 'delete email mailboxes';
    case UpdateEmailMailboxes = 'update email mailboxes';
    case ViewEmailMailboxes = 'view email mailboxes';

    case CreateTelegramSettings = 'create telegram settings';
    case DeleteTelegramSettings = 'delete telegram settings';
    case ExportTelegramSettings = 'export telegram settings';
    case ToggleTelegramSettings = 'toggle telegram settings';
    case UpdateTelegramSettings = 'update telegram settings';
    case ViewTelegramSettings = 'view telegram settings';

    case ManageSystemSettings = 'manage system settings';
    case UpdateSystemSettings = 'update system settings';
    case ViewSystemSettings = 'view system settings';

    case DeleteProfile = 'delete profile';
    case UpdateProfile = 'update profile';
    case ViewProfile = 'view profile';

    case ExportReports = 'export reports';
    case ViewReports = 'view reports';

    case ManageSystemAdministration = 'manage system administration';

    case ViewSystemLogs = 'view system logs';

    case ManageBackups = 'manage backups';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission) => $permission->value, self::cases());
    }
}
