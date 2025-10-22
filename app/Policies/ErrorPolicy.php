<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Error;

class ErrorPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any errors.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['view errors', 'manage errors']);
    }

    /**
     * Determine whether the user can view the error.
     */
    public function view(User $user, Error $error): bool
    {
        return $user->hasAnyPermission(['view errors', 'manage errors']);
    }

    /**
     * Determine whether the user can create errors.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage errors');
    }

    /**
     * Determine whether the user can update the error.
     */
    public function update(User $user, Error $error): bool
    {
        return $user->hasPermissionTo('manage errors');
    }

    /**
     * Determine whether the user can delete the error.
     */
    public function delete(User $user, Error $error): bool
    {
        return $user->hasPermissionTo('manage errors');
    }

    /**
     * Determine whether the user can restore the error.
     */
    public function restore(User $user, Error $error): bool
    {
        return $user->hasPermissionTo('manage errors');
    }

    /**
     * Determine whether the user can permanently delete the error.
     */
    public function forceDelete(User $user, Error $error): bool
    {
        return $user->hasPermissionTo('manage errors');
    }
}