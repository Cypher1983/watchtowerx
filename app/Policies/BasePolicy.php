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