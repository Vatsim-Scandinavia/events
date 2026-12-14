<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Event;
use App\Models\Fir;
use App\Models\User;
use App\Services\Auth\Authorization;
use App\Services\Auth\Controllers;
use App\Services\Auth\Where;

/**
 * What someone may do with an event, which depends on the FIR that runs it: a role held in
 * EKDK covers EKDK's events only, a role held across the hub covers every event.
 *
 * Administrators pass every check before these run (see AppServiceProvider).
 */
class EventPolicy
{
    public function __construct(private Authorization $authorization, private Controllers $controllers) {}

    /**
     * Everyone sees published events. Drafts only show to staff who can view or manage events
     * in the event's FIR.
     */
    public function view(?User $user, Event $event): bool
    {
        if (! $event->isDraft()) {
            return true;
        }

        return $user !== null
            && ($this->holds($user, Permission::ManageEvents, $event) || $this->holds($user, Permission::ViewEvents, $event));
    }

    /**
     * Create an event run by the given FIR. Without one, whether they may create events in
     * any FIR at all, which decides whether the create page is offered.
     */
    public function create(User $user, ?Fir $fir = null): bool
    {
        $where = $fir !== null
            ? Where::in($fir)
            : Where::anywhere();

        return $this->authorization->holds($user, Permission::ManageEvents, $where);
    }

    /**
     * Make a Draft visible to everyone.
     */
    public function publish(User $user, Event $event): bool
    {
        return $this->holds($user, Permission::ManageEvents, $event);
    }

    public function update(User $user, Event $event): bool
    {
        return $this->holds($user, Permission::ManageEvents, $event);
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->holds($user, Permission::ManageEvents, $event);
    }

    /**
     * Cancel or restore the event, or one of its dates.
     */
    public function cancel(User $user, Event $event): bool
    {
        return $this->holds($user, Permission::ManageEvents, $event);
    }

    /**
     * Set up positions and shifts, lay and publish rosters, and remove anyone's booking.
     */
    public function manageStaffing(User $user, Event $event): bool
    {
        return $this->holds($user, Permission::ManageStaffing, $event);
    }

    /**
     * See staffing as staff do (everyone's interest, rosters before they're published),
     * without necessarily being able to change it.
     */
    public function viewStaffing(User $user, Event $event): bool
    {
        return $this->manageStaffing($user, $event) || $this->holds($user, Permission::ViewEvents, $event);
    }

    /**
     * Staff the event as a Controller: book shifts, show interest and be rostered.
     */
    public function staff(User $user, Event $event): bool
    {
        return $this->controllers->isControllerFor($user, $event);
    }

    /**
     * Whether the user holds the permission Hub-wide or in the FIR that runs the event.
     */
    private function holds(User $user, Permission $permission, Event $event): bool
    {
        return $this->authorization->holds($user, $permission, Where::in($event->fir));
    }
}
