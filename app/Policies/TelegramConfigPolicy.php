<?php

namespace App\Policies;

use App\Models\TelegramConfig;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TelegramConfigPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view telegram settings');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('view telegram settings');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create telegram settings');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('update telegram settings');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('delete telegram settings');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('delete telegram settings');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('delete telegram settings');
    }

    /**
     * Determine whether the user can toggle the active status.
     */
    public function toggleActive(User $user, TelegramConfig $telegramConfig): bool
    {
        return $user->hasPermissionTo('toggle telegram settings');
    }
}
