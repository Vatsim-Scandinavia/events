<?php

namespace App\Enums;

/**
 * Everything a role can be allowed to do. Code asks the policies, which decide from these.
 */
enum Permission: string
{
    /** Create, edit and delete events. */
    case ManageEvents = 'manage-events';

    /** Set up positions and shifts, see everyone's interest and publish rosters. */
    case ManageStaffing = 'manage-staffing';

    /** See every event and its staffing as staff do, without changing anything. */
    case ViewEvents = 'view-events';

    /** See every user and assign their roles. */
    case ManageUsers = 'manage-users';

    /**
     * Every permission's name.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::ManageEvents => 'Manage events',
            self::ManageStaffing => 'Manage staffing',
            self::ViewEvents => 'View all events',
            self::ManageUsers => 'Manage users',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManageEvents => 'Create, edit and delete events and their dates.',
            self::ManageStaffing => 'Set up positions and shifts, see everyone’s interest and publish rosters.',
            self::ViewEvents => 'See every event and its staffing as staff do, without changing anything.',
            self::ManageUsers => 'See every user and assign their roles.',
        };
    }
}
