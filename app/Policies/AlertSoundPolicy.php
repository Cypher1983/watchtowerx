<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AlertSound;
use App\Models\User;

/**
 * The alert sound library, the sound each event plays and the master switch
 * are all one permission. Playing a sound is also for those who may watch
 * the Ops Board, as its TV plays them.
 */
class AlertSoundPolicy extends BasePolicy
{
    public function manage(User $user): bool
    {
        return $this->allows($user, Permission::ManageAlertSounds);
    }

    public function viewAny(User $user): bool
    {
        return $this->manage($user);
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user, AlertSound $alertSound): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user, AlertSound $alertSound): bool
    {
        return $this->manage($user);
    }

    public function restore(User $user, AlertSound $alertSound): bool
    {
        return $this->manage($user);
    }

    public function play(User $user, AlertSound $alertSound): bool
    {
        return $this->allows($user, Permission::ViewOpsBoard) || $this->manage($user);
    }
}
