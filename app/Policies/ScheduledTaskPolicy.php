<?php

namespace App\Policies;

use App\Models\ScheduledTask;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ScheduledTaskPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['view scheduled tasks', 'manage scheduled tasks']) ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasAnyPermission(['view scheduled tasks', 'manage scheduled tasks']) ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage scheduled tasks') ||
               $user->hasRole('admin');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('manage scheduled tasks') ||
               $user->hasRole('admin');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('manage scheduled tasks') ||
               $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can toggle enabled status.
     */
    public function toggleEnabled(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('manage scheduled tasks') ||
               $user->hasRole('admin');
    }
}
