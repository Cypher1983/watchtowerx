<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EmailRoutingRule;
use App\Models\User;

class EmailRoutingRulePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewEmailMailboxes);
    }

    public function view(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $this->allows($user, Permission::ViewEmailMailboxes);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::UpdateEmailMailboxes);
    }

    public function update(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $this->allows($user, Permission::UpdateEmailMailboxes);
    }

    public function delete(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $this->allows($user, Permission::UpdateEmailMailboxes);
    }
}
