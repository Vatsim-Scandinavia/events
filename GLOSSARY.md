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
