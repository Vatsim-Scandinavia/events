<?php

namespace App\Console\Commands;

use App\Auth\RoleAssignments;
use App\Auth\Roles;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Hands out the first Admin role, before anyone can do it from the admin pages.
 */
#[Signature('users:make-admin {cid : The VATSIM CID of someone who has signed in before}')]
#[Description('Give a user the Admin role')]
class MakeAdmin extends Command
{
    public function handle(RoleAssignments $roleAssignments): int
    {
        $user = User::query()->find($this->argument('cid'));

        if (! $user) {
            $this->error('Nobody with that CID has signed in yet.');

            return self::FAILURE;
        }

        try {
            $roleAssignments->give($user, Roles::ADMINISTRATOR);
        } catch (ValidationException) {
            $this->info("{$user->name} is already an Administrator.");

            return self::SUCCESS;
        }

        $this->info("{$user->name} is now an Administrator.");

        return self::SUCCESS;
    }
}
