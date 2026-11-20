<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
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
        return $this->allows($user, Permission::ViewScheduledTasks);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::ViewScheduledTasks);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateScheduledTasks);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::UpdateScheduledTasks);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::DeleteScheduledTasks);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::DeleteScheduledTasks);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::DeleteScheduledTasks);
    }

    /**
     * Determine whether the user can toggle enabled status.
     */
    public function toggleEnabled(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::ToggleScheduledTasks);
    }

    /**
     * Determine whether the user can execute the task.
     */
    public function execute(User $user, ScheduledTask $scheduledTask): bool
    {
        return $this->allows($user, Permission::ExecuteScheduledTasks);
    }
}
