<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmailMailbox;
use App\Models\User;

class EmailMailboxPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view email mailboxes');
    }

    public function view(User $user, EmailMailbox $emailMailbox): bool
    {
        return $user->hasPermissionTo('view email mailboxes');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create email mailboxes');
    }

    public function update(User $user, EmailMailbox $emailMailbox): bool
    {
        return $user->hasPermissionTo('update email mailboxes');
    }

    public function delete(User $user, EmailMailbox $emailMailbox): bool
    {
        return $user->hasPermissionTo('delete email mailboxes');
    }

    public function restore(User $user, EmailMailbox $emailMailbox): bool
    {
        return $user->hasPermissionTo('delete email mailboxes');
    }

    public function forceDelete(User $user, EmailMailbox $emailMailbox): bool
    {
        return $user->hasPermissionTo('delete email mailboxes');
    }
}
