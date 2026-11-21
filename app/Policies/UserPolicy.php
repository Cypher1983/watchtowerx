<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewUsers);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        // Users can view their own profile or those with view users permission
        return $user->id === $model->id ||
            $this->allows($user, Permission::ViewUsers);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateUsers);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $model): bool
    {
        // Users can update their own profile or those with update users permission
        return $user->id === $model->id ||
            $this->allows($user, Permission::UpdateUsers);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        // Users cannot delete themselves, only those with delete users permission
        return $user->id !== $model->id &&
            $this->allows($user, Permission::DeleteUsers);
    }

    /**
     * Determine whether the user can activate or deactivate the model. Editing your
     * own profile is allowed; switching your own account off is not.
     */
    public function toggleStatus(User $user, User $model): bool
    {
        return $user->id !== $model->id && $this->allows($user, Permission::UpdateUsers);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return $this->allows($user, Permission::DeleteUsers);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return $this->allows($user, Permission::DeleteUsers);
    }

    /**
     * Determine whether the user can manage roles and permissions.
     */
    public function manageRoles(User $user, User $model): bool
    {
        // Users cannot manage their own roles, but admins (handled by BasePolicy) can manage any roles
        return $user->id !== $model->id && $this->allows($user, Permission::ManageUserRoles);
    }

    public function export(User $user): bool
    {
        return $this->allows($user, Permission::ExportUsers);
    }
}
