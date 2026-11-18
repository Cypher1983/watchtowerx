<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EmailMailbox;
use App\Models\User;

class EmailMailboxPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewEmailMailboxes);
    }

    public function view(User $user, EmailMailbox $emailMailbox): bool
    {
        return $this->allows($user, Permission::ViewEmailMailboxes);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateEmailMailboxes);
    }

    public function update(User $user, EmailMailbox $emailMailbox): bool
    {
        return $this->allows($user, Permission::UpdateEmailMailboxes);
    }

    public function delete(User $user, EmailMailbox $emailMailbox): bool
    {
        return $this->allows($user, Permission::DeleteEmailMailboxes);
    }

    public function restore(User $user, EmailMailbox $emailMailbox): bool
    {
        return $this->allows($user, Permission::DeleteEmailMailboxes);
    }

    public function forceDelete(User $user, EmailMailbox $emailMailbox): bool
    {
        return $this->allows($user, Permission::DeleteEmailMailboxes);
    }
}
