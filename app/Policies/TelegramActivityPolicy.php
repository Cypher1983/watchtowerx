<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\TelegramActivity;
use App\Models\User;

class TelegramActivityPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any telegram activities.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewTelegramActivity);
    }

    /**
     * Determine whether the user can view the telegram activity.
     */
    public function view(User $user, TelegramActivity $telegramActivity): bool
    {
        return $this->allows($user, Permission::ViewTelegramActivity);
    }

    /**
     * Resend a failed or held message: for those who may change the Telegram
     * settings, since a resend posts to a channel again.
     */
    public function resend(User $user, TelegramActivity $telegramActivity): bool
    {
        return $this->allows($user, Permission::ViewTelegramActivity)
            && $this->allows($user, Permission::UpdateTelegramSettings);
    }
}
