# VATSIM Event Hub

An event hub for a single VATSIM vACC: pilots find events, controllers staff them, and staff plan them.

## People and sign-in

**Member**:
A person on the VATSIM network, known by their CID.
_Avoid_: VATSIM user, pilot (as a generic word for a person)

**Account**:
The Hub's own record of a Member, created the first time they sign in.
_Avoid_: Profile, user record

**Sign-in Provider**:
A service that vouches for a Member's CID when they sign in: VATSIM Connect or VATSCA Handover. A Hub offers every one it has set up, though one is recommended.
_Avoid_: Auth provider, OAuth server, SSO

**Member Details**:
What a Sign-in Provider says about a Member that the Hub keeps on their Account: name, first name, email, rating and subdivision.
_Avoid_: VATSIM details, profile data

## Roles and permissions

**Permission**:
One thing a Role can allow: managing events, managing staffing, viewing all events, or managing users.

**Role**:
A named set of Permissions. Every Hub has Administrator, Event Staff and vACC Staff; admins can add more.

**Role Assignment**:
An Account holding a Role, either Hub-wide or in one FIR.
_Avoid_: User role

**Hub-wide**:
Applying in every FIR, as opposed to in one FIR.
_Avoid_: Global

**Administrator**:
The Role that allows everything, everywhere, including running the Hub's own settings. Always Hub-wide, and the Hub always has at least one.
_Avoid_: Admin (as a role name), super-admin

**Controller**:
An Account that may staff events (book shifts, show interest, be rostered), Hub-wide or in a FIR. Being a Controller is not a Role.

**Controller Grant**:
A stored decision that an Account is a Controller Hub-wide or in one FIR, given by hand or by the Controller Source.

**Controller Rule**:
A switchable rule that makes every Member rated S1 or above in the vACC's subdivision a Controller, Hub-wide.

**Controller Source**:
An Integration that decides who is a Controller, such as Control Center's roster. While it is in charge, the Controller Rule steps aside.

**Pilot**:
An Account with no Role that is not a Controller anywhere.

## Events and staffing

**Occurrence**:
One date of an Event, with its own start and end. An Event that repeats has many.
_Avoid_: Date (as a noun for the record), instance, session

**Roster**:
Who works which position during one Occurrence.

**Shift**:
A stretch of time on one position that staff set up for an Event staffed through Shifts, repeated on each of its Occurrences.

**Shift Booking**:
A Controller taking a Shift on one Occurrence. It puts them on the Roster at once, first come, first served.
_Avoid_: Reservation, signup

**Roster Entry**:
A Controller placed by staff on a position for part of an Occurrence of an Event staffed through Open Interest. Controllers see it only once the Roster is published.

**Published Roster**:
A Roster from Staffing Interest that staff have made visible to everyone. Until then, only staff see it, and Staffing Interest for that Occurrence is still waiting for an answer.

**Staffing Interest**:
A Controller's request to work an Occurrence of an Event staffed through Open Interest: which positions they'd like and their Availability, for staff to build the Roster from. Showing interest doesn't put anyone on the Roster.
_Avoid_: Signup, application, booking (that is a Shift Booking)

**Availability**:
The stretches of time during one Occurrence a Controller says they can work, given as part of their Staffing Interest.
_Avoid_: Interest window (that is when Staffing Interest can be shown), slot

**Staffing change**:
A write that changes who works which position when, on one or more Occurrences: a Shift Booking made or cancelled, the staffing plan saved, a Roster published or unpublished, the staffing mode switched, an Event published, or Occurrences added, moved, cancelled, restored or removed. Integrations follow every one.
_Avoid_: Staffing update, roster change (a Roster is only one part of it)

## Discord

**Hub message**:
A message the Hub posts in Discord and keeps up to date: an Announcement, a Reminder or a Roster message.
_Avoid_: Discord message (that is any message in a channel, including what people write)

**Roster channel**:
A text channel in the vACC's Discord server that belongs to exactly one Event and keeps the Roster of its next Occurrence, plus any coordination about that Occurrence.
_Avoid_: Staffing channel, event channel

**Roster message**:
The Hub's one message in a Roster channel, showing the Roster of the Event's next Occurrence that isn't cancelled.

**Clearing**:
Removing every message from a Roster channel except pinned messages and the Roster message, once an Occurrence that wasn't cancelled has ended.
_Avoid_: Reset, purge, cleanup

**Events channel**:
The one Hub-wide text channel in the vACC's Discord server where Announcements and Reminders are posted.

**Announcement**:
The Hub's one message in the Events channel for an Event, kept up to date with what it shows until it is Withdrawn.
_Avoid_: Event post, published message

**Reminder**:
The Hub's message in the Events channel shortly before one Occurrence starts, pinging the Event notification role. Cancelled Occurrences get none.
_Avoid_: Notification, alert

**Event notification role**:
The one Discord role whose members want a ping before each Occurrence.

**Withdrawing**:
Deleting a Hub message once there is nothing left for it to show: an Announcement or Reminder that no longer points at anything still to come, an Announcement up long enough to go stale, or a Roster message whose Event no longer has a Roster channel. An Announcement or Reminder that staff delete in Discord counts as Withdrawn and is never posted again; a Roster message comes back.
_Avoid_: Clearing (that removes what people wrote in a Roster channel), purge
