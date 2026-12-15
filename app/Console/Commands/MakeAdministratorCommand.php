<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\RoleAssignments;
use App\Services\Auth\Roles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Hands out the first Administrator role, before anyone can do it from the admin pages.
 */
#[Signature('users:make-admin {cid : The VATSIM CID of someone who has signed in before}')]
#[Description('Give a user the Administrator role')]
class MakeAdministratorCommand extends Command
{
    public function handle(RoleAssignments $roleAssignments, Authorization $authorization): int
    {
        $user = User::query()->find($this->argument('cid'));

        if (! $user) {
            $this->error('Nobody with that CID has signed in yet.');

            return self::FAILURE;
        }

        try {
            $roleAssignments->give($user, Roles::Administrator);
        } catch (ValidationException) {
            // Refused as held already, but someone may have taken it away since: only report what's true now.
            if (! $authorization->isAdministrator($user->fresh())) {
                $this->error("{$user->name} couldn’t be made an Administrator. Try again.");

                return self::FAILURE;
            }

            $this->info("{$user->name} is already an Administrator.");

            return self::SUCCESS;
        }

        $this->info("{$user->name} is now an Administrator.");

        return self::SUCCESS;
    }
}
