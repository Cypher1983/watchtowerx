<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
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
        return $this->allows($user, Permission::ViewTelegramSettings);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::ViewTelegramSettings);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateTelegramSettings);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::UpdateTelegramSettings);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::DeleteTelegramSettings);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::DeleteTelegramSettings);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::DeleteTelegramSettings);
    }

    /**
     * Determine whether the user can toggle the active status.
     */
    public function toggleActive(User $user, TelegramConfig $telegramConfig): bool
    {
        return $this->allows($user, Permission::ToggleTelegramSettings);
    }
}
