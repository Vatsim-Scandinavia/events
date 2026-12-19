# One Shift model, stored per Occurrence, for both Staffing Modes

Who covers which ATC Position used to be stored two ways. Open Booking kept `PositionShift` rows on the Event as offsets from its start, shared by every Occurrence, with a `ShiftBooking` per Occurrence. Open Interest kept `RosterEntry` rows on one Occurrence with exact times. We now store both as Shifts: each Shift belongs to one Occurrence and one ATC Position, has exact times, and holds at most one Controller in a nullable column. Booking a Shift fills that column, assigning it does the same, and unbooking clears it, so `ShiftBooking` and `RosterEntry` go away.

Under Open Booking the Event keeps a list of **Shift Templates** (the former `PositionShift` rows, still offsets). Every Occurrence gets its own Shifts copied from them, each linked to the Shift Template it came from. The bookings are not copied. One Occurrence can't differ from the Shift Templates yet. Under Open Interest only the ATC Positions are carried over: staff create Shifts on each Occurrence and assign a Controller to each, and these Shifts have no Shift Template.

## Considered Options

- **Keep both models**: two ways to answer one question, and every reader of the Roster (the public page, the API, Discord, Control Center, notes) has to handle both.
- **A separate booking table keyed by Shift**: keeps a second model only to enforce "at most one Controller", which a column on the Shift does already.
- **Copy each Occurrence's Shifts forward from the previous Occurrence** in place of Shift Templates: Occurrences are created up to six months ahead at once, so a change to one date would only flow forward if something copied it again.
- **Let one Occurrence differ from the Shift Templates**: left out for now to keep today's behaviour. A Shift without a Shift Template is already possible, so this can be added without changing the model.

## Consequences

- Editing the Shift Templates changes the Shifts on every Occurrence that hasn't started. Occurrences that have started are never touched. A Shift whose ATC Position or times change loses its Controller. Removing a Shift Template deletes its upcoming Shifts and their bookings. The planner's warning counts the bookings lost on every upcoming Occurrence, not only the one on screen.
- Shift Templates are soft-deleted, so past Shifts keep their link. Past bookings are no longer lost when a Shift Template is moved or removed, or when the Staffing Mode is switched.
- Switching Staffing Mode deletes Shifts only on Occurrences that haven't ended. Past Rosters stay visible whatever the current mode.
- New Occurrences get copies of the Shift Templates under Open Booking and no Shifts under Open Interest. When an Occurrence moves, its Shifts move by the same amount of time and keep their Controllers. An Event can't be shortened past the end of its Shifts, in either mode.
- Under Open Interest, a Shift without a Controller is visible only to staff in the planner. The public page, the API, Discord and Control Center only see Shifts that have a Controller.
- `/api/v1` only grows, so its roster items keep their shape. `kind` is `shift` for a Shift with a Shift Template and `rosterEntry` for one without, which stays correct after a Staffing Mode switch. The `id` is the Shift Template's id for `shift` items, as before, and the Shift's id for `rosterEntry` items.
- One migration moves the data, and it has to run on SQLite, MySQL and PostgreSQL:
  - Roster Entries are copied into Shifts with their existing ids, so v1 `rosterEntry` ids stay the same. PostgreSQL's id counter is reset afterwards.
  - Every existing Occurrence, including past and cancelled ones, gets a Shift for every Shift Template, open or booked, so v1 lists the same items as before.
  - Control Center booking keys become `shift:{id}`. `roster_entry` keys change only their source. `shift_booking` keys point to the Shift made from the same Shift Template and Occurrence. Nothing already pushed is deleted and created again upstream. Note keys follow the same scheme.
  - The migration can't be reversed, because it keeps existing ids. The way back is a database backup, and the release notes say so.
- The model, the migration, the Control Center keys and v1 must ship together. A partial release would make the push delete and recreate bookings upstream.
