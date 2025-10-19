<?php

namespace App\Policies;

use App\Models\MonitoredSystem;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class MonitoredSystemPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['view monitored systems', 'manage monitored systems']) ||
               $user->hasAnyRole(['admin', 'manager', 'viewer']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasAnyPermission(['view monitored systems', 'manage monitored systems']) ||
               $user->hasAnyRole(['admin', 'manager', 'viewer']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage monitored systems') ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasPermissionTo('manage monitored systems') ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasPermissionTo('manage monitored systems') ||
               $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can toggle the active status.
     */
    public function toggleActive(User $user, MonitoredSystem $monitoredSystem): bool
    {
        return $user->hasPermissionTo('manage monitored systems') ||
               $user->hasAnyRole(['admin', 'manager']);
    }
}
