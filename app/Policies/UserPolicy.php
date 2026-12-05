<?php

namespace App\Policies;

use App\Auth\Authorization;
use App\Auth\Where;
use App\Models\User;

/**
 * Who may see Accounts on the user admin pages. Anyone who manages users, Hub-wide or in a FIR,
 * may see everyone: a FIR's user managers must find newcomers before they hold any role there.
 * Which roles and Controller Grants they may then give or take away is decided where it's done,
 * in RoleAssignments and Controllers.
 *
 * Administrators pass every check before these run (see AppServiceProvider).
 */
class UserPolicy
{
    public function __construct(private Authorization $authorization) {}

    /**
     * List and search every Account.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorization->managesUsers($user, Where::anywhere());
    }

    /**
     * Open an Account, with its roles and where it's a Controller.
     */
    public function view(User $user, User $account): bool
    {
        return $this->authorization->managesUsers($user, Where::anywhere());
    }

    /**
     * See Members' email addresses and find Members by them. Only Administrators may, through
     * Gate::before, so Member Details stay private from user managers.
     */
    public function viewEmail(User $user): bool
    {
        return false;
    }
}
