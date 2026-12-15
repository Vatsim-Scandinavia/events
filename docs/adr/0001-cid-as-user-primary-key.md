# The CID is the User's primary key

A User's primary key is their VATSIM CID, stored in `users.id` without auto-increment, rather than a surrogate key with a unique `vatsim_cid` column. Every Sign-in Provider vouches for a CID and VATSIM guarantees it is unique per VATSIM member, so it already identifies a User; a second key only added a column to keep in sync and a lookup at every sign-in. Keeping the column named `id` means foreign keys, sessions and Laravel's auth keep working unchanged.

## Consequences

- Users can't be created without knowing the CID, so factories and seeders set `id` explicitly.
- Switching this back once real data exists means rewriting every foreign key.
