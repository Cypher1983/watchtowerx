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
        return $user->hasAnyPermission(['view monitored systems', 'manage monitored systems']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Isp $isp): bool
    {
        return $user->hasAnyPermission(['view monitored systems', 'manage monitored systems']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('manage monitored systems');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('manage monitored systems');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('manage monitored systems');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('manage monitored systems');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Isp $isp): bool
    {
        return $user->hasPermissionTo('manage monitored systems');
    }
}
