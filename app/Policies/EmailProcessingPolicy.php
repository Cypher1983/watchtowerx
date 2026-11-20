<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EmailProcessing;
use App\Models\User;

class EmailProcessingPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any email processing records.
     */
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ViewEmailProcessing);
    }

    /**
     * Determine whether the user can view the email processing record.
     */
    public function view(User $user, EmailProcessing $emailProcessing): bool
    {
        return $this->allows($user, Permission::ViewEmailProcessing);
    }
}
