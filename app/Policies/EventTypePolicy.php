<?php

namespace App\Policies;

use App\Models\EventType;
use App\Models\User;

/**
 * Who may manage event types. Only Administrators may, and they pass every check before these
 * run (see AppServiceProvider). Every method returns false on purpose (see ADR 0002).
 */
class EventTypePolicy
{
    /**
     * List the event types. Only Administrators may.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Add an event type. Only Administrators may.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Rename an event type. Only Administrators may.
     */
    public function update(User $user, EventType $eventType): bool
    {
        return false;
    }

    /**
     * Delete an event type. Only Administrators may.
     */
    public function delete(User $user, EventType $eventType): bool
    {
        return false;
    }
}
