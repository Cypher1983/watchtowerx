<?php

namespace App\Policies;

use App\Models\Isp;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class IspPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view isps');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('view isps');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create isps');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('update isps');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('delete isps');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('delete isps');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('delete isps');
    }

    /**
     * Determine whether the user can toggle the active status.
     */
    public function toggleActive(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('toggle isps');
    }

    public function export(User $user): bool
    {
        return $user->hasPermissionTo('export isps');
    }
}
