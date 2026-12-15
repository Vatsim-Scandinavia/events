# Our own Roles and Permissions, checked only through policies

We keep our own Role, Permission and Role Assignment model instead of installing spatie/laravel-permission, and borrow its conventions: code checks abilities through Laravel's gates and policies, never roles, and every "may they?" question is answered by a policy. spatie scopes permissions with "teams", one current team per request, but our checks are scoped per record: a Role Assignment counts when it is Hub-wide or in this Event's Owning FIR, and one request checks many events across FIRs. Permissions also mean nothing without code, so they stay an enum rather than database rows, and Controller Access is separate from Roles, either automatic (from a User's Controller Rating or an Integration) or manual, which no role package models.

Administrators are recognised by checks in one place, `Gate::before`, so the Permission checks and policies never ask about them. Policies for the areas only Administrators may touch (Roles, FIRs, event types, integrations, site settings) therefore return `false` from every method on purpose. Rules that must hold even for Administrators, such as keeping at least one Administrator or not deleting a built-in Role, are rules about the data, raised as validation errors, not policy decisions.

## Consequences

- Policies can't filter queries, so list filters stay query scopes built on the same Permission checks, and tests prove each scope agrees with its policy.
- Queries never pass through `Gate::before`, so the few that must include Administrators (the list filters, and who may staff an event) count them themselves, through `Authorization`'s one definition of an Administrator.
- A new Administrator-only area needs a policy that returns `false`, not an `isAdministrator` check.
- Moving to spatie later means migrating Role Assignments and replacing FIR scoping with a per-check team switch.
