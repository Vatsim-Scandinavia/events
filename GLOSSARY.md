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
