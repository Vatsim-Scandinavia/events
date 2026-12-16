# Emergencies

We do not assign blame. The whole team owns what reaches production, and every emergency is a chance to learn.

## During an emergency

- Keep a cool head. A correct fix beats a fast one that might be wrong.
- Have a colleague review every change, however small.
- Make only the minimal fix. No unrelated changes, no performance work.
- If a bug exposes data publicly or to people who should not see it, take the application down immediately with `php artisan down`.

## After an emergency

Meet with the people involved and discuss:

- What went wrong.
- How it could have been prevented.
- What changes to the application will stop it happening again.
- How our procedures should change.
