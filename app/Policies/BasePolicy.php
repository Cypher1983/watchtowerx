<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

abstract class BasePolicy
{
    /**
     * Check if the user is an admin.
     * Admins have access to everything.
     */
    protected function isAdmin(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * checkPermissionTo() denies when a permission row is missing, whereas
     * hasPermissionTo() throws PermissionDoesNotExist and surfaces as a 500.
     */
    protected function allows(User $user, Permission $permission): bool
    {
        return $user->checkPermissionTo($permission->value);
    }

    /**
     * Whether the user holds every one of these permissions (by name), through
     * any of their roles or directly. Used so nobody hands out access they lack.
     *
     * @param  iterable<string>  $names
     */
    protected function holdsAll(User $user, iterable $names): bool
    {
        $held = $user->getAllPermissions()->pluck('name');

        return collect($names)->every(fn (string $name): bool => $held->contains($name));
    }

    /**
     * Perform pre-authorization checks.
     * Admins are automatically authorized for all actions.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return null; // Continue with normal authorization
    }
}