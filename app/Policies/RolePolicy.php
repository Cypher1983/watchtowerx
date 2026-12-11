<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RolePolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewRoles);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Role $role): bool
    {
        return $this->allows($user, Permission::ViewRoles);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateRoles);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Role $role): bool
    {
        return $this->allows($user, Permission::UpdateRoles);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Role $role): bool
    {
        // Cannot delete admin role
        if ($role->isAdmin()) {
            return false;
        }

        // Cannot delete role if it has users assigned
        if ($role->users()->count() > 0) {
            return false;
        }

        return $this->allows($user, Permission::DeleteRoles);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Role $role): bool
    {
        return $this->allows($user, Permission::DeleteRoles);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Role $role): bool
    {
        // Same rules as delete
        return $this->delete($user, $role);
    }

    /**
     * Determine whether the user can manage permissions for the role.
     */
    public function managePermissions(User $user, Role $role): bool
    {
        return $this->allows($user, Permission::ManageRolePermissions);
    }

    /**
     * Setting a role's permissions to $permissions: besides managing role
     * permissions, a non-admin may only add or remove permissions they hold,
     * and may not touch the admin role. Admins pass through before().
     *
     * @param  list<string>  $permissions
     */
    public function grantPermissions(User $user, Role $role, array $permissions): bool
    {
        if (! $this->managePermissions($user, $role) || $role->isAdmin()) {
            return false;
        }

        $current = $role->exists ? $role->permissions->pluck('name') : collect();
        $requested = collect($permissions)->unique();
        $changed = $requested->diff($current)->merge($current->diff($requested));

        return $this->holdsAll($user, $changed);
    }

    public function export(User $user): bool
    {
        return $this->allows($user, Permission::ExportRoles);
    }
}
