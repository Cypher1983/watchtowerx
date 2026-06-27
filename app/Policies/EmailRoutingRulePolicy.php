<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmailRoutingRule;
use App\Models\User;

class EmailRoutingRulePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view email mailboxes');
    }

    public function view(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $user->hasPermissionTo('view email mailboxes');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('update email mailboxes');
    }

    public function update(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $user->hasPermissionTo('update email mailboxes');
    }

    public function delete(User $user, EmailRoutingRule $emailRoutingRule): bool
    {
        return $user->hasPermissionTo('update email mailboxes');
    }
}
