<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Where;

/**
 * Who may see Users on the admin pages. Anyone who manages users, Hub-wide or in a FIR, may see
 * everyone: a FIR's user managers must find newcomers before they hold any role there. Which roles
 * they may then give or take away is decided by RoleAssignmentPolicy, and which Controller Access
 * by ControllerAccessPolicy.
 *
 * Administrators pass every check before these run (see AppServiceProvider).
 */
class UserPolicy
{
    public function __construct(private Authorization $authorization) {}

    /**
     * List and search every User.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorization->managesUsers($user, Where::anywhere());
    }

    /**
     * Open a User, with their roles and Controller Access.
     */
    public function view(User $user, User $viewedUser): bool
    {
        return $this->authorization->managesUsers($user, Where::anywhere());
    }

    /**
     * See Users' email addresses and find Users by them. Only Administrators may, through
     * Gate::before, so email addresses stay private from Users who can manage users.
     */
    public function viewEmail(User $user): bool
    {
        return false;
    }
}
