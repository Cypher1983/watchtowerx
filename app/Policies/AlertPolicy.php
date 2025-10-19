<?php

namespace App\Policies;

use App\Models\Alert;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AlertPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['view alerts', 'manage alerts']) ||
               $user->hasAnyRole(['admin', 'manager', 'viewer']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Alert $alert): bool
    {
        return $user->hasAnyPermission(['view alerts', 'manage alerts']) ||
               $user->hasAnyRole(['admin', 'manager', 'viewer']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage alerts') ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Alert $alert): bool
    {
        return $user->hasPermissionTo('manage alerts') ||
               $user->hasAnyRole(['admin', 'manager']);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Alert $alert): bool
    {
        return $user->hasPermissionTo('manage alerts') ||
               $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Alert $alert): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Alert $alert): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can acknowledge alerts.
     */
    public function acknowledge(User $user, Alert $alert): bool
    {
        return $user->hasAnyPermission(['view alerts', 'manage alerts']) ||
               $user->hasAnyRole(['admin', 'manager', 'viewer']);
    }
}
