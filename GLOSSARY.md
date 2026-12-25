# VATSIM Event Hub

Where a single vACC plans, publishes and staffs its VATSIM events.

## Language

### The Hub

**Hub**:
The single application a vACC hosts to run its events. One Hub belongs to exactly one vACC.
_Avoid_: Site, installation, portal, app

**vACC**:
The VATSIM organisation that hosts the Hub, and controls the airspace of one or more FIRs.

**FIR**:
A Flight Information Region the vACC covers.
_Avoid_: Area

**Hub-wide**:
Applying to every FIR on the Hub, rather than to a single one.
_Avoid_: Across the hub, global

### People

**VATSIM member**:
Anyone with a VATSIM CID, whether or not they have ever signed in to the Hub. Always written in full.
_Avoid_: Member

**Visitor**:
Someone browsing the Hub without signing in. Not a visiting controller, who comes from another vACC to control here.
_Avoid_: Guest

**User**:
Anyone who has signed in to the Hub. A User can be several of the below at once, such as both Staff and a Controller.
_Avoid_: Account, member

**Controller**:
A User with Controller Access, so they may control within the vACC in one or more of its FIRs. Includes visiting controllers who have been given it.

**Controller Access**:
A User's right to control, either Hub-wide or in one FIR. It is **automatic** when it follows from their Controller Rating or the Control Center roster, and **manual** when given by a User with permission.
_Avoid_: Controller Rule, Controller Grant, Controller Source

**Controller Rating**:
A VATSIM member's rating for controlling, such as S1 or C1.
_Avoid_: Rating (on its own)

**Endorsement**:
Extra permission to control a certain position or area, as recorded in Control Center.

**Pilot**:
A User with a Pilot Rating of P0 or higher. A Pilot can be a Controller too.

**Pilot Rating**:
A VATSIM member's rating for flying, such as P0 or P1.
_Avoid_: Rating (on its own)

**Staff**:
A User who is part of the vACC's staff team. Says nothing about what they may do on the Hub, which their Roles decide.

**Administrator**:
A User with administrative privileges Hub-wide, such as a member of the vACC's tech department.
_Avoid_: Admin

**Role**:
A named set of permissions a User holds, either Hub-wide or in one FIR. Describe what someone may do by their permissions, not by naming a specific Role.

### Events

**Event**:
Something the vACC invites pilots and controllers to, with its own name, description and ATC Positions. Takes place at one or more airports, on one or more Occurrences.

**Owning FIR**:
The one FIR that has ownership of an Event. An Event can involve several FIRs, but always has exactly one Owning FIR, which decides who can manage it.

**Participating FIR**:
Any other FIR involved in an Event, having accepted a FIR Invitation. Its Controllers can staff the Event and its staff can see the Draft and its Staffing, but it has no say in who can manage it.

**FIR Invitation**:
The Owning FIR asking another FIR to take part in an Event. A User with permission to manage Events in the invited FIR **accepts** or **declines** it, and only once accepted does that FIR become a Participating FIR.
_Avoid_: Invitation (on its own), invite

**Occurrence**:
One date an Event takes place on. Shifts and Rosters belong to an Occurrence, not to the Event. Interface text may say "date" instead.
_Avoid_: Instance, session

**Repeating Event**:
An Event with more than one Occurrence, laid out by a repeat rule.
_Avoid_: Series, recurring event

**Draft**:
An Event that hasn't been published yet, so only those with permission can see it.
_Avoid_: Hidden, unpublished event

**Published**:
An Event that everyone can see. It can't become a Draft again.

**Cancelled**:
An Event or a single Occurrence that won't take place. Its Staffing is kept, so it can be **Restored**. Not the same as deleted, which is permanent.
_Avoid_: Called off, archived

**Slot**:
A reserved arrival or departure for a Pilot at an Event. Never a Controller's time on an ATC Position, which is a Shift.

### Staffing

**Staffing**:
The arrangement of which Controllers cover an Event's ATC Positions. Controllers "staff" an Event; Users with permission to manage Staffing "plan" it.

**Staffing Mode**:
How an Event's Shifts get their Controllers: Open Booking, Open Interest, or none when the Event isn't staffed through the Hub.

**Open Booking**:
The Staffing Mode where Controllers book Shifts themselves, first come, first served.
_Avoid_: Pre-defined shifts

**Open Interest**:
The Staffing Mode where Controllers show Staffing Interest and are then assigned Shifts.

**ATC Position**:
A position a Controller can staff, identified by its callsign, such as EKCH_TWR.
_Avoid_: Position (on its own), station, sector

**ATC Position Catalogue**:
The Hub's list of known ATC Positions to pick from when planning Staffing.

**Section**:
A labelled group in an Event's list of ATC Positions.

**Shift**:
A stretch of time on an ATC Position on one Occurrence, covered by at most one Controller. The Controller either **books** it or is **assigned** to it, depending on the Staffing Mode.
_Avoid_: Roster Entry, slot

**Shift Template**:
One Shift an Open Booking Event puts on each of its Occurrences, timed from the Occurrence's start. Each Occurrence's Shifts are copied from these; the bookings are not.
_Avoid_: Layout, pre-defined shift

**Roster**:
All the Shifts on one Occurrence: who works which ATC Position, and when. Say "publish the Roster" or "publish the Event", never only "publish"; unlike an Event, a Roster can be unpublished.

**Shift Booking**:
A Controller booking a Shift for themselves. Being assigned a Shift is not a booking.
_Avoid_: Booking (on its own)

**Staffing Interest**:
A Controller's wish to staff an Occurrence: the ATC Positions they want and their Availability.
They can **withdraw** it later.
_Avoid_: Application, sign-up

**Availability**:
When a Controller is free to control during an Occurrence.
_Avoid_: Window

**Interest Period**:
When Controllers can show Staffing Interest in an Occurrence.
_Avoid_: Window

### Integrations

**Integration**:
A connection to one external system, such as Control Center or Discord, that can be switched on for the whole Hub.
_Avoid_: Plugin, connector

**Integration Feature**:
One job an Integration can do, switched on separately. It can **need** another Integration Feature on, as Clearing needs Roster Messages, and only does its job while that one is on too.

**Sync**:
One run of an Integration Feature bringing data in from its external system.
_Avoid_: Import

**Held Sync**:
A Sync that changed nothing because it would have removed suspiciously much, and is waiting for an Administrator to approve it.

**Control Center roster**:
Control Center's list of who is active as a controller, used to determine who may control within the vACC and each of its FIRs. Always written in full, as it has nothing to do with an Occurrence's Roster.

**Events Channel**:
The one Discord channel where the Hub posts news about all Events.

**Roster Channel**:
An Event's own Discord channel, showing its Roster Message. Belongs to exactly one Event.

**Discord Message**:
A message the Hub posts and keeps up to date in Discord: an Announcement, a Reminder or a Roster Message. The Hub **removes** it once it's no longer relevant.
_Avoid_: Hub message

**Announcement**:
The Discord Message in the Events Channel posted when an Event is published.

**Reminder**:
The Discord Message in the Events Channel posted shortly before an Occurrence starts.

**Roster Message**:
The Discord Message in a Roster Channel showing the Roster of the Event's next Occurrence.

**Clearing**:
Emptying a Roster Channel after an Occurrence has ended, leaving only pinned messages and the Roster Message.
