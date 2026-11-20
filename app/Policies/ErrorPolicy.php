<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Error;

class ErrorPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any errors.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewErrors);
    }

    /**
     * Determine whether the user can view the error.
     */
    public function view(User $user, Error $error): bool
    {
        return $this->allows($user, Permission::ViewErrors);
    }

    /**
     * Determine whether the user can create errors.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateErrors);
    }

    /**
     * Determine whether the user can update the error.
     */
    public function update(User $user, Error $error): bool
    {
        return $this->allows($user, Permission::UpdateErrors);
    }

    /**
     * Determine whether the user can delete the error.
     */
    public function delete(User $user, Error $error): bool
    {
        return $this->allows($user, Permission::DeleteErrors);
    }

    /**
     * Determine whether the user can restore the error.
     */
    public function restore(User $user, Error $error): bool
    {
        return $this->allows($user, Permission::DeleteErrors);
    }

    /**
     * Determine whether the user can permanently delete the error.
     */
    public function forceDelete(User $user, Error $error): bool
    {
        return $this->allows($user, Permission::DeleteErrors);
    }
}
