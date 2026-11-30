# The CID is the Account's primary key

An Account's primary key is the Member's VATSIM CID, stored in `users.id` without auto-increment, rather than a surrogate key with a unique `vatsim_cid` column. Every Sign-in Provider vouches for a CID and VATSIM guarantees it is unique per Member, so it already identifies an Account; a second key only added a column to keep in sync and a lookup at every sign-in. Keeping the column named `id` means foreign keys, sessions and Laravel's auth keep working unchanged.

## Consequences

- Accounts can't be created without knowing the CID, so factories and seeders set `id` explicitly.
- Switching this back once real data exists means rewriting every foreign key.
