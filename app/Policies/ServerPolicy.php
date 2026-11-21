<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Server;
use App\Models\User;

class ServerPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewServers);
    }

    public function view(User $user, Server $server): bool
    {
        return $this->allows($user, Permission::ViewServers);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::CreateServers);
    }

    public function update(User $user, Server $server): bool
    {
        return $this->allows($user, Permission::UpdateServers);
    }

    public function delete(User $user, Server $server): bool
    {
        return $this->allows($user, Permission::DeleteServers);
    }

    public function restore(User $user, Server $server): bool
    {
        return $this->allows($user, Permission::DeleteServers);
    }
}
