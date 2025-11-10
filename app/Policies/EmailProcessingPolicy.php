<?php

namespace App\Policies;

use App\Models\EmailProcessing;
use App\Models\User;

class EmailProcessingPolicy extends BasePolicy
{
    /**
     * Determine whether the user can view any email processing records.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view email processing');
    }

    /**
     * Determine whether the user can view the email processing record.
     */
    public function view(User $user, EmailProcessing $emailProcessing): bool
    {
        return $user->hasPermissionTo('view email processing');
    }
}
