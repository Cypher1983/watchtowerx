<?php

namespace App\Policies;

use App\Models\ScheduledTask;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ScheduledTaskPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view scheduled tasks');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('view scheduled tasks');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create scheduled tasks');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('update scheduled tasks');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('delete scheduled tasks');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('delete scheduled tasks');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('delete scheduled tasks');
    }

    /**
     * Determine whether the user can toggle enabled status.
     */
    public function toggleEnabled(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('toggle scheduled tasks');
    }

    /**
     * Determine whether the user can execute the task.
     */
    public function execute(User $user, ScheduledTask $scheduledTask): bool
    {
        return $user->hasPermissionTo('execute scheduled tasks');
    }
}
