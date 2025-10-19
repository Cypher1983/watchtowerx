<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        // Users can view their own profile or those with manage users permission
        return $user->id === $model->id ||
               $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $model): bool
    {
        // Users can update their own profile or those with manage users permission
        return $user->id === $model->id ||
               $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        // Users cannot delete themselves, only those with manage users permission
        return $user->id !== $model->id &&
               $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return $user->hasPermissionTo('manage users');
    }

    /**
     * Determine whether the user can manage roles and permissions.
     */
    public function manageRoles(User $user, User $model): bool
    {
        // Users cannot manage their own roles, but admins (handled by BasePolicy) can manage any roles
        return $user->id !== $model->id && $user->hasPermissionTo('manage users');
    }
}
