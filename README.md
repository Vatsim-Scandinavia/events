# VATSIM Event Hub

An event hub for a single VATSIM vACC. Pilots find upcoming events, their airports, routes and briefings; Controllers book shifts or show interest in staffing; Users who can manage staffing plan positions, shifts and rosters.

The words used here and in the app (Occurrence, Shift Booking, Staffing Interest and so on) are defined in [GLOSSARY.md](GLOSSARY.md).

## Features

- **Events** with banners, airports, suggested routes, a slot link and a briefing link. Events can repeat weekly, every other week or monthly, and single dates (Occurrences) or whole events can be cancelled and restored.
- **Drafts and publishing**: a new event starts as a Draft, seen only by Users who can view or manage events in its FIR. Publishing it shows it to everyone and, with the Discord Integration's Event announcements switched on, announces it in the events channel. The Announcement is kept up to date with the event's next date and removed once no date is left to come, or after a stale limit (14 days unless set otherwise). With Event reminders switched on too, a Reminder pinging the event notification role goes up there shortly before each date (two hours unless set otherwise) and is removed once the date ends. If Discord can't be reached, publishing still works and the Hub tries again.
- **Roster Messages on Discord**: with the Discord Integration's Roster messages switched on, each event can have its own Discord channel. A single message there always shows the next date's roster, kept up to date as Controllers book and the staffing is planned. Bookings are only made on the Hub.
- **Two ways to staff an event**, chosen per event:
  - *Open Booking*: shifts are laid out per position on a timeline, and Controllers make Shift Bookings first come, first served.
  - *Open Interest*: Controllers show Staffing Interest in the positions they want, with their Availability, and a roster of Roster Entries is built and published from that.
- **Roles and Controller Access per FIR**: see [Roles](#roles) and [Controller Access](#controller-access).
- **Live network stats** from the VATSIM data feed on the home page.

Times are shown in UTC unless someone picks another time zone in their settings. Whoever creates an event picks the time zone its times are entered in, which also keeps a repeating event at the same local time across daylight saving changes.

## Roles

| Role | Can |
| --- | --- |
| Administrator | Everything. Always held Hub-wide, and the only role that can change the vACC's settings, FIRs, event types and role definitions, or give someone Administrator. |
| Event Staff | Create, edit, publish and cancel events, and plan their staffing. |
| vACC Staff | See every event and its staffing, including Drafts, without changing anything. |

Every role except Administrator can be held Hub-wide or in a single FIR, where it only covers that FIR's events. Administrators can change what the built-in roles allow and create more roles. People who manage users in a FIR can only give roles there, and only ones that allow nothing beyond what they can do there themselves.

Someone with neither a role nor Controller Access shows as a Pilot.

## Controller Access

Booking shifts, showing Staffing Interest and being put on rosters takes Controller Access, not a role. Anyone who has it, Hub-wide or in a single FIR, is a Controller. Administrators can staff every event without it.

- **Automatic**: when *Give Controller Access by Controller Rating* is switched on under **Admin → Settings**, Users rated S1 or above in the vACC's subdivision have it Hub-wide, for as long as they are. With Control Center's roster sync switched on, that decides it instead, FIR by FIR, from its first successful sync.
- **Manual**: anyone with permission to manage users can give it, Hub-wide or in one FIR, for example to visiting controllers. Automatic changes never take manual Controller Access away.

## Stack

Laravel 13 (PHP 8.3+) with Inertia v3, React 19, TypeScript, Tailwind CSS 4 and shadcn/ui. Roles and their permissions are the app's own. SQLite works out of the box; MySQL 8.4 and PostgreSQL 18 work too, and CI runs the tests on all three.

## Getting started

```bash
composer run setup
```

This installs dependencies, creates a local `.env` from `.env.example` (switched to `APP_ENV=local` and `APP_DEBUG=true`; the example file itself defaults to production, so a copy of it on a server fails safe), generates the app key, runs the migrations and builds the frontend. Then:

1. The vACC's name, division, subdivision, website and logo are set by an Administrator under **Admin → Settings** once the Hub is running. To lock any of these but the logo instead, so they can't be changed in the app, set them in `.env`:

   ```env
   VACC_NAME="Example vACC"
   VACC_DIVISION="Example Division"
   VACC_SUBDIVISION=SCA
   VACC_WEBSITE=https://example.org
   ```

   FIRs are added under **Admin → FIRs**. For the Scandinavian FIRs on a fresh database, run `php artisan db:seed --class=FirSeeder`.

   Keys and secrets for VATSIM sign-in are only ever set in `.env`. Integrations, such as Control Center and Discord, are set up under **Admin → Integrations**, or locked from `.env`. Each event's own Discord webhook is set on the event's form.

2. Set up sign-in with [VATSIM Connect](https://auth.vatsim.net). Create an OAuth client there, or in the sandbox at `https://auth-dev.vatsim.net`, with the redirect URL `APP_URL/auth/vatsim/callback` (for example `http://127.0.0.1:8000/auth/vatsim/callback`), and add its details:

   ```env
   VATSIM_CONNECT_CLIENT_ID=your-client-id
   VATSIM_CONNECT_SECRET=your-client-secret
   # Optional: defaults to /auth/vatsim/callback on APP_URL.
   VATSIM_CONNECT_REDIRECT=
   # Optional: defaults to https://auth.vatsim.net. Use https://auth-dev.vatsim.net with a sandbox client.
   VATSIM_CONNECT_BASE_URL=
   ```

   The client must be allowed the `full_name`, `vatsim_details` and `email` scopes. People are matched by CID, and their name, email, rating and subdivision are refreshed each time they sign in.

   VATSIM Scandinavia can sign in through [Handover](https://github.com/Vatsim-Scandinavia/handover) too. Ask for a Handover OAuth client with the redirect URL `APP_URL/auth/handover/callback`, and add:

   ```env
   HANDOVER_CLIENT_ID=your-client-id
   HANDOVER_SECRET=your-client-secret
   # Optional: defaults to /auth/handover/callback on APP_URL.
   HANDOVER_REDIRECT=
   # Optional: defaults to https://handover.vatsim-scandinavia.org.
   HANDOVER_BASE_URL=
   ```

   Every provider with a client id and secret gets a button on the sign-in page, though setting up one is recommended. Handover vouches for the same CIDs, so a VATSIM member lands on the same User through either.

   To skip VATSIM Connect, use the development links on the sign-in page (`/sign-in`). With `APP_ENV=local` it offers one-click sign-in, through [spatie/laravel-login-link](https://github.com/spatie/laravel-login-link), as each of the sandbox's test VATSIM members, CIDs 10000001 to 10000010, which are the seeded people. It only works with `APP_ENV=local` on `localhost`, `127.0.0.1` or a `.test` host, and the package is a dev dependency, so it isn't installed in the Docker image.

3. Add example events and users (an Administrator, holders of the Event Staff role, controllers of several ratings and an observer):

   ```bash
   php artisan db:seed
   ```

4. Start the app, the Vite dev server and log tailing together:

   ```bash
   composer run dev
   ```

To make someone an Administrator once they have signed in:

```bash
php artisan users:make-admin <vatsim-cid>
```

## Development

| Task | Command |
| --- | --- |
| Run the tests | `composer test` |
| Format PHP | `vendor/bin/pint` |
| Lint and format TypeScript | `npm run lint` and `npm run format` |
| Type-check TypeScript | `npm run typecheck` |
| Build the frontend | `npm run build` |

Backend code lives in `app/`, with domain logic such as the staffing rules and Integrations in `app/Services`. Pages are in `resources/js/pages`, shared components in `resources/js/components`. CI runs the tests, type check, lint and formatting on every push to `main` and every pull request to `main`. Pull request titles follow [Conventional Commits](https://www.conventionalcommits.org) (`feat:`, `fix:`, `refactor:`…), because each pull request is squashed into one commit on `main` and the changelog is written from them.

## Deploying

The hub ships as a Docker image. Each release is published as `ghcr.io/vatsim-scandinavia/events:v2.0.0`, and `:v2.0` and `:v2` follow the newest release of their line; every push to `main` publishes `:main`. [compose.yaml](compose.yaml) runs `:v2` unless `HUB_VERSION` in `.env` names another tag, such as `v2.0.0` to pin a release or `main`. It runs the image with a scheduler, a queue worker and one storage volume for uploads, logs and SQLite; its comments cover the settings. Starting the container migrates the database, which also creates the built-in roles, and caches the configuration.

**Background jobs.** These run through Laravel's scheduler (`php artisan schedule:work` in the Compose setup, or `php artisan schedule:run` every minute from cron):

- `events:extend-repeats` (daily) adds new dates to events that repeat indefinitely.
- `model:prune` (daily) forgets Integration sync runs older than 90 days.
- The syncs of Integrations switched on under Admin → Integrations, such as Control Center's roster (hourly), positions (daily) and booking push (hourly sweep), and the Discord roster messages and announcements sweeps (every five minutes) and reminders sweep (every minute).

**Queue worker.** Integration syncs, "Sync now", pushing bookings to Control Center and updating Discord roster messages, announcements and reminders are queued, so something must run `php artisan queue:work`. Without a worker they wait in the `jobs` table and never run. The Compose setup has a `queue` service for this. It runs `queue:work --max-time=3600`, so it stops after an hour and Docker starts it again. Run it as a long-lived process rather than from cron: jobs then run within seconds, and retries after Control Center outages keep their delays. If cron is all you have, `php artisan queue:work --stop-when-empty --max-time=50` every minute works, with up to a minute's delay. The image's code is loaded when the worker starts, so restart it (or replace its container) after deploying a new image.

**Discord.** Event announcements are a feature of the Discord Integration, switched on under Admin → Integrations with the webhook of the channel to announce in. Setting `DISCORD_EVENTS_WEBHOOK` locks that webhook. Installs that already had it set are switched on when they upgrade, so they keep announcing. Announcements posted before the Hub kept them up to date are left alone; delete those by hand. Event reminders are switched on there too, using the same webhook, with the role to ping (its ID), the lead time and the announcements' stale limit set alongside it. Roster messages are switched on there too; then whoever can manage an event pastes a webhook from the event's own channel (Edit Channel → Integrations → Webhooks) into **Roster channel webhook** on the event's form. The Hub keeps one message in that channel, edited as staffing changes and moved on to the next date once one ends.

**Settings.** On a public server set at least `APP_ENV=production` (or `staging`), `APP_DEBUG=false`, an `https://` `APP_URL`, `LOG_STACK=daily`, `LOG_LEVEL=warning`, `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`. Put the hub behind a reverse proxy that handles HTTPS and name it in `TRUSTED_PROXIES`. Requests for any host but `APP_URL`'s are refused. `.env.example` lists all of these.

**First Administrator.** Sign in once through VATSIM, then run `php artisan users:make-admin <vatsim-cid>` (with Compose: `docker compose exec app php artisan users:make-admin <vatsim-cid>`).

### Releasing

Versions follow [semantic versioning](https://semver.org): a breaking change, such as an upgrade that needs more than pulling the new image, bumps the major version.

Releases are cut by [release-please](https://github.com/googleapis/release-please) from the commits on `main`:

1. After each push to `main`, release-please keeps a Release PR open. It holds the next version, worked out from the commits since the last release (`feat:` bumps the minor version, `fix:` the patch, a `!` such as `feat!:` the major), and its [CHANGELOG.md](CHANGELOG.md) entry.
2. Edit the Release PR's changelog if it needs it, calling out anything breaking, and merge it when you want to release.
3. CI then tags the release and publishes it on GitHub, and publishes the image it tested for that commit as `:v2.1.0`, `:v2.1` and `:v2`.

A tag with a suffix, such as `v2.1.0-rc.1`, is a pre-release for trying out on a staging server. Push it on a commit of `main` whose CI run has finished, and that commit's image is published under that tag alone.

## License

The hub is free software under the [GNU General Public License v3.0](LICENSE).
