<?php

namespace App\Policies;

use App\Models\TelegramActivity;
use App\Models\User;

class TelegramActivityPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any telegram activities.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view telegram activity');
    }

    /**
     * Determine whether the user can view the telegram activity.
     */
    public function view(User $user, TelegramActivity $telegramActivity): bool
    {
        return $user->hasPermissionTo('view telegram activity');
    }
}
