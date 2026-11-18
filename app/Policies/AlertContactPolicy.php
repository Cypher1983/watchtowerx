<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AlertContact;
use App\Models\User;

class AlertContactPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewAlertContacts);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ManageAlertContacts);
    }

    public function update(User $user, AlertContact $alertContact): bool
    {
        return $this->allows($user, Permission::ManageAlertContacts);
    }

    public function toggleActive(User $user, AlertContact $alertContact): bool
    {
        return $this->allows($user, Permission::ManageAlertContacts);
    }

    public function delete(User $user, AlertContact $alertContact): bool
    {
        return $this->allows($user, Permission::ManageAlertContacts);
    }
}
