# Changelog

## [2.2.0](https://github.com/Vatsim-Scandinavia/events/compare/v2.1.1...v2.2.0) (2026-12-25)


### Features

* store both Staffing Modes as Shifts on an Occurrence ([#389](https://github.com/Vatsim-Scandinavia/events/issues/389)) ([0f3b4be](https://github.com/Vatsim-Scandinavia/events/commit/0f3b4be6027e8cec67fe6f7ea159c58020d1e5ab))


### Bug fixes

* **deps:** update dependencies to fix security advisories and lint warnings ([#396](https://github.com/Vatsim-Scandinavia/events/issues/396)) ([781f766](https://github.com/Vatsim-Scandinavia/events/commit/781f76635ad8136db438d546a604f4c8964e5c0c))
* make shifts removable again and stop alerts pushing the page down ([#373](https://github.com/Vatsim-Scandinavia/events/issues/373)) ([c95c6c3](https://github.com/Vatsim-Scandinavia/events/commit/c95c6c3dd8f4a30b8b91341673cee09cc54d034f))
* serve Vite from 127.0.0.1 so dev styles pass the CSP ([44328d7](https://github.com/Vatsim-Scandinavia/events/commit/44328d78ddb6dbfe16ffea4cde18e4561558e042))


### Performance

* ask the database for the event page once, not once per position ([#376](https://github.com/Vatsim-Scandinavia/events/issues/376)) ([6788803](https://github.com/Vatsim-Scandinavia/events/commit/678880383486e9b4a5c84cfb554f767f1a90e014))

## [2.1.1](https://github.com/Vatsim-Scandinavia/events/compare/v2.1.0...v2.1.1) (2026-12-12)


### Bug fixes

* repair links the old editor saved escaped in Event descriptions ([#353](https://github.com/Vatsim-Scandinavia/events/issues/353)) ([48fa2aa](https://github.com/Vatsim-Scandinavia/events/commit/48fa2aac0e51497d6d77ae4d255fdf597dc8bc52))

## [2.1.0](https://github.com/Vatsim-Scandinavia/events/compare/v2.0.1...v2.1.0) (2026-12-12)


### Features

* keep Discord Announcements up to date and post Reminders before each date ([#338](https://github.com/Vatsim-Scandinavia/events/issues/338)) ([38cef90](https://github.com/Vatsim-Scandinavia/events/commit/38cef9030b2b7f05f6b62254b74e42d0fcc192dc))
* require every Section to have a name ([#343](https://github.com/Vatsim-Scandinavia/events/issues/343)) ([dab73a8](https://github.com/Vatsim-Scandinavia/events/commit/dab73a8caa2ae03d5ce67524cca5604570aca9d8))
* show the Roster message as a Components V2 card ([#342](https://github.com/Vatsim-Scandinavia/events/issues/342)) ([7d9be5a](https://github.com/Vatsim-Scandinavia/events/commit/7d9be5a429c5f1d289bfcfde3f0eb057b3b069c1)), closes [#340](https://github.com/Vatsim-Scandinavia/events/issues/340)


### Bug fixes

* count Event descriptions as readers see them and wrap long links ([#352](https://github.com/Vatsim-Scandinavia/events/issues/352)) ([9b29ca3](https://github.com/Vatsim-Scandinavia/events/commit/9b29ca3fa68e73e177ea75887574c447416123bd))

## [2.0.1](https://github.com/Vatsim-Scandinavia/events/compare/v2.0.0...v2.0.1) (2026-12-12)


### Bug fixes

* upgrade databases made by the 2.0 release candidates ([#334](https://github.com/Vatsim-Scandinavia/events/issues/334)) ([d43194a](https://github.com/Vatsim-Scandinavia/events/commit/d43194ad49f34756acd0bc76a9d2f22f0c85860d))

## [2.0.0](https://github.com/Vatsim-Scandinavia/events/compare/v1.2.2...v2.0.0) (2026-12-09)


### ⚠ BREAKING CHANGES

* 2.0 is a rewrite of the Hub, not an upgrade of 1.x. It shares no code or database schema with 1.2.2, so a 1.x install can't be migrated in place: install 2.0 fresh, with its own database. Calendars, events and staffing from 1.x are not carried over.
* The 1.x API is gone: the token-authenticated `/api/calendars`, `/api/events` and `/api/staffings` endpoints, including the ones that wrote data. 2.0 has a read-only public API under `/api/v1` with events, occurrences and an occurrence's roster.
* Start from the new `.env.example`, because most settings changed:
  * Sign-in uses VATSIM Connect (`VATSIM_CONNECT_*`) and/or VATSIM Scandinavia's Handover (`HANDOVER_*`) instead of the generic `OAUTH_*` settings.
  * Control Center and Discord are Integrations, set up under Admin → Integrations. `CC_API_URL` and `CC_API_TOKEN` became `CONTROL_CENTER_URL` and `CONTROL_CENTER_TOKEN`, and `DISCORD_WEBHOOK` became `DISCORD_EVENTS_WEBHOOK`. Setting any of them locks that value.
  * The `APP_OWNER_*`, `APP_LOGO`, `MAIL_*`, `SENTRY_LARAVEL_DSN`, `SPATIE_LOGIN_LINK_HOST` and Pusher settings are gone. The vACC is now described by `VACC_*`.
* Deploy the image `ghcr.io/vatsim-scandinavia/events:v2` with [compose.yaml](https://github.com/Vatsim-Scandinavia/events/blob/main/compose.yaml). It serves HTTP on port 80 only (1.x also exposed 443), so terminate TLS at a reverse proxy, and it needs the scheduler and queue worker that `compose.yaml` runs beside it. Starting the container migrates the database itself.

### Features

* add a sign-in page with local-only dev links and drop the playground ([b51f409](https://github.com/Vatsim-Scandinavia/events/commit/b51f40988f9a8e9baeada01f7b1916fa994bb3cb))
* add a versioned public read API with Events endpoints ([#123](https://github.com/Vatsim-Scandinavia/events/issues/123)) ([34a71ab](https://github.com/Vatsim-Scandinavia/events/commit/34a71abdbff3bed8ed88c34a78e72cec51ec9d0f)), closes [#119](https://github.com/Vatsim-Scandinavia/events/issues/119)
* add an Occurrences feed to the public API ([b6569bd](https://github.com/Vatsim-Scandinavia/events/commit/b6569bd9300ae1b9d2cf9edf7c0418e6959a30b3)), closes [#120](https://github.com/Vatsim-Scandinavia/events/issues/120)
* add Control Center with a roster sync that hands out Controller per FIR ([#137](https://github.com/Vatsim-Scandinavia/events/issues/137)) ([4c49911](https://github.com/Vatsim-Scandinavia/events/commit/4c4991105a920c6fa84be8e8a351738ead32ffc7))
* add our own OAuth client and one way to apply Member Details ([db4e734](https://github.com/Vatsim-Scandinavia/events/commit/db4e734ee4ea8dc2d8df41bd8d2e1a28ff7dad8d))
* add sections between positions ([#174](https://github.com/Vatsim-Scandinavia/events/issues/174)) ([43db3d2](https://github.com/Vatsim-Scandinavia/events/commit/43db3d2d82c5f477a23b0955325ad263c55f7772)), closes [#172](https://github.com/Vatsim-Scandinavia/events/issues/172)
* add the Integrations framework, admin page and Controller source ([#135](https://github.com/Vatsim-Scandinavia/events/issues/135)) ([3de18cd](https://github.com/Vatsim-Scandinavia/events/commit/3de18cd79f55444cebf66bb9b71ef6585296a874))
* add the Position catalogue, filled by Control Center's Position sync ([#138](https://github.com/Vatsim-Scandinavia/events/issues/138)) ([a63f862](https://github.com/Vatsim-Scandinavia/events/commit/a63f862122a6578d7267d7fe358a8913e24817fd))
* Administrator alone runs hub configuration ([#95](https://github.com/Vatsim-Scandinavia/events/issues/95)) ([2988478](https://github.com/Vatsim-Scandinavia/events/commit/2988478164fd6b6f478694db68c0e90d0ea41695))
* announce published Events on Discord ([#101](https://github.com/Vatsim-Scandinavia/events/issues/101)) ([f7b3a27](https://github.com/Vatsim-Scandinavia/events/commit/f7b3a272c4b20e40676f74ad0d72ada6a52e77d2))
* clear Roster channels once an Occurrence has ended ([#299](https://github.com/Vatsim-Scandinavia/events/issues/299)) ([99e2712](https://github.com/Vatsim-Scandinavia/events/commit/99e2712bd15091e1f8c27dad3dff731360997abf))
* draft and publish Events ([#99](https://github.com/Vatsim-Scandinavia/events/issues/99)) ([126cb51](https://github.com/Vatsim-Scandinavia/events/commit/126cb51d94521fc088e6c9b0d6c76acb5de0ae73))
* filter the events list by FIR and airport ([#215](https://github.com/Vatsim-Scandinavia/events/issues/215)) ([c234f8f](https://github.com/Vatsim-Scandinavia/events/commit/c234f8f2cbe9f831be48408ae9a98fb4103e228a)), closes [#201](https://github.com/Vatsim-Scandinavia/events/issues/201)
* give events a short plain-text Summary ([#177](https://github.com/Vatsim-Scandinavia/events/issues/177)) ([c7ebad0](https://github.com/Vatsim-Scandinavia/events/commit/c7ebad06239cfa01c1b4a2947f820d2ccca2e1c1)), closes [#175](https://github.com/Vatsim-Scandinavia/events/issues/175)
* harden the app for running behind a proxy ([#103](https://github.com/Vatsim-Scandinavia/events/issues/103)) ([f2b619b](https://github.com/Vatsim-Scandinavia/events/commit/f2b619bbb7477b99d1ceab33545a1d6ffb58389f))
* initial codebase ([236ee70](https://github.com/Vatsim-Scandinavia/events/commit/236ee703e08309ff78ba27ec626f5585644453c5))
* keep a Roster message in each Event's Discord channel ([#163](https://github.com/Vatsim-Scandinavia/events/issues/163)) ([43f3caf](https://github.com/Vatsim-Scandinavia/events/commit/43f3cafebf8b14a3a6fd07996913f81f5f272033))
* keep Drafts out of staffing and the home page ([#100](https://github.com/Vatsim-Scandinavia/events/issues/100)) ([c49b74d](https://github.com/Vatsim-Scandinavia/events/commit/c49b74d0898ee7d9730f4499d2ee41d018430ee0))
* let admins brand the Hub with a Brand theme ([#146](https://github.com/Vatsim-Scandinavia/events/issues/146)) ([#147](https://github.com/Vatsim-Scandinavia/events/issues/147)) ([312f8d0](https://github.com/Vatsim-Scandinavia/events/commit/312f8d09e4cd5fede5a38a9f2b95a866bd63c6d9))
* let users choose how their name is shown, defaulting to first name ([#184](https://github.com/Vatsim-Scandinavia/events/issues/184)) ([fb2e0da](https://github.com/Vatsim-Scandinavia/events/commit/fb2e0da1cfc99fdd3ead6b4710e77506ac20f688))
* link previews for Hub pages ([#180](https://github.com/Vatsim-Scandinavia/events/issues/180)) ([52b140a](https://github.com/Vatsim-Scandinavia/events/commit/52b140ae76ef10b59e7cf2e2adab6f9fd0f750d8))
* list an Occurrence's published Roster in the public API ([#126](https://github.com/Vatsim-Scandinavia/events/issues/126)) ([f176b42](https://github.com/Vatsim-Scandinavia/events/commit/f176b423b8595c418f4486df8ee55d0338706502)), closes [#122](https://github.com/Vatsim-Scandinavia/events/issues/122)
* list an Occurrence's shifts in the public API ([1087d2e](https://github.com/Vatsim-Scandinavia/events/commit/1087d2e6da02142dbd05534c2ee3e6f4a19056d2)), closes [#121](https://github.com/Vatsim-Scandinavia/events/issues/121)
* make Controller eligibility a Controllers module instead of a role ([1894ecf](https://github.com/Vatsim-Scandinavia/events/commit/1894ecf9d0f114f678f112cab9d4e1b274be09b6))
* make Discord an Integration, with Event announcements moved out of the core ([#162](https://github.com/Vatsim-Scandinavia/events/issues/162)) ([6ff89b6](https://github.com/Vatsim-Scandinavia/events/commit/6ff89b67bcdce1165672a7642ad24636299f3c7b))
* make the VATSIM sync safe for sandbox accounts ([#102](https://github.com/Vatsim-Scandinavia/events/issues/102)) ([7eb842c](https://github.com/Vatsim-Scandinavia/events/commit/7eb842cffe87c8afbf8055b8a324f5b05f871725)), closes [#91](https://github.com/Vatsim-Scandinavia/events/issues/91)
* manage users within your own FIRs ([#96](https://github.com/Vatsim-Scandinavia/events/issues/96)) ([af1b6dd](https://github.com/Vatsim-Scandinavia/events/commit/af1b6dd27d56db659f1ae6fdec1248a16fb9a421))
* package the Hub as a Docker image ([#104](https://github.com/Vatsim-Scandinavia/events/issues/104)) ([03aed94](https://github.com/Vatsim-Scandinavia/events/commit/03aed94d264bc83ea4245dea332ed7b4c1f4e24f)), closes [#90](https://github.com/Vatsim-Scandinavia/events/issues/90)
* publish a playground image with sample data and dev sign-in ([#117](https://github.com/Vatsim-Scandinavia/events/issues/117)) ([3423ca1](https://github.com/Vatsim-Scandinavia/events/commit/3423ca126adf4910bb2575ce7aa97a41b1615f19))
* publish a versioned image and draft a release for each version tag ([#168](https://github.com/Vatsim-Scandinavia/events/issues/168)) ([f7d3a98](https://github.com/Vatsim-Scandinavia/events/commit/f7d3a988ec31a41222b1844b38325b8add5eec39))
* push staffing to Control Center as event bookings ([#139](https://github.com/Vatsim-Scandinavia/events/issues/139)) ([207d0b3](https://github.com/Vatsim-Scandinavia/events/commit/207d0b31e28f44fd0ff831591d8c0b35a831575b))
* readable event URLs with an ID and a slug ([#182](https://github.com/Vatsim-Scandinavia/events/issues/182)) ([fd04504](https://github.com/Vatsim-Scandinavia/events/commit/fd0450473892734e89788bc1bb42e7e6c12765c4)), closes [#181](https://github.com/Vatsim-Scandinavia/events/issues/181)
* refresh every Account's Member Details daily, with their tokens first ([e4c1524](https://github.com/Vatsim-Scandinavia/events/commit/e4c1524353d93389dc9e8897bcd3053b8c967577))
* reorder positions on the staffing planner ([#173](https://github.com/Vatsim-Scandinavia/events/issues/173)) ([b79cdff](https://github.com/Vatsim-Scandinavia/events/commit/b79cdff40de45b014cba68a9943c4d5b5473f40b)), closes [#171](https://github.com/Vatsim-Scandinavia/events/issues/171)
* replace the Brand theme with a VATSIM Scandinavia theme ([#148](https://github.com/Vatsim-Scandinavia/events/issues/148)) ([6d1564c](https://github.com/Vatsim-Scandinavia/events/commit/6d1564ce7f6c541c58c95977f7f81d699e4708f9))
* serve pre-defined shifts from the roster API endpoint ([#152](https://github.com/Vatsim-Scandinavia/events/issues/152)) ([62abe71](https://github.com/Vatsim-Scandinavia/events/commit/62abe71c6af0c85e0f99a3d966516d935d70f618)), closes [#151](https://github.com/Vatsim-Scandinavia/events/issues/151)
* show email addresses to Administrators only ([#98](https://github.com/Vatsim-Scandinavia/events/issues/98)) ([a114e78](https://github.com/Vatsim-Scandinavia/events/commit/a114e788a48e2edd7e49507b709966759d47ce50)), closes [#83](https://github.com/Vatsim-Scandinavia/events/issues/83)
* show Integrations' staffing notes, starting with endorsement warnings ([#140](https://github.com/Vatsim-Scandinavia/events/issues/140)) ([4402606](https://github.com/Vatsim-Scandinavia/events/commit/4402606611f94818a2b9254964ddae3543283ce8))
* sign in through our own SignIn module and drop Socialite ([99442b1](https://github.com/Vatsim-Scandinavia/events/commit/99442b1ab4904262a7e1d791a5238233c47ead33))
* sign in through VATSIM Scandinavia's Handover ([#145](https://github.com/Vatsim-Scandinavia/events/issues/145)) ([a3e0c6d](https://github.com/Vatsim-Scandinavia/events/commit/a3e0c6d8485051b750b8a27a45b0b7cb412597af))
* simpler user menu, with roles on a Profile page ([#179](https://github.com/Vatsim-Scandinavia/events/issues/179)) ([2ff2b0f](https://github.com/Vatsim-Scandinavia/events/commit/2ff2b0ff240534f8812990bb96029e5ef0ad3ce4)), closes [#178](https://github.com/Vatsim-Scandinavia/events/issues/178)
* use the glossary's words in the UI ([#107](https://github.com/Vatsim-Scandinavia/events/issues/107)) ([dfeb073](https://github.com/Vatsim-Scandinavia/events/commit/dfeb07396bc940b9778e70b9f2ba7284e85cec9b)), closes [#87](https://github.com/Vatsim-Scandinavia/events/issues/87)


### Bug fixes

* correct admin layouts and event time labels ([#200](https://github.com/Vatsim-Scandinavia/events/issues/200)) ([3850b58](https://github.com/Vatsim-Scandinavia/events/commit/3850b5862f8ea854160aa3dbf6f760fd32b68391))
* **deps:** update dependencies to fix security advisories ([#333](https://github.com/Vatsim-Scandinavia/events/issues/333)) ([0bfd7db](https://github.com/Vatsim-Scandinavia/events/commit/0bfd7db01f81cbc163e574344d437086c0a7a9a1))
* even spacing on the front-page event cards ([#185](https://github.com/Vatsim-Scandinavia/events/issues/185)) ([c86cb59](https://github.com/Vatsim-Scandinavia/events/commit/c86cb594aaadc1c2bc4287cfbfcfda9b1e4acc05))
* even spacing on the rest of the landing page ([#187](https://github.com/Vatsim-Scandinavia/events/issues/187)) ([cd0b32c](https://github.com/Vatsim-Scandinavia/events/commit/cd0b32c4652005789e8629f280ac09a8189ee7a3))
* give the event page's staffing section a clear structure ([#191](https://github.com/Vatsim-Scandinavia/events/issues/191)) ([e2c84ba](https://github.com/Vatsim-Scandinavia/events/commit/e2c84bad821420c8c58a3c1726513f38b2cc69ed))
* group the landing-page hero and stop repeating the next event ([#186](https://github.com/Vatsim-Scandinavia/events/issues/186)) ([c751d1f](https://github.com/Vatsim-Scandinavia/events/commit/c751d1fa1934817df911e1bbbe4a99d154e0fc85))
* harden the Docker image and its CI after review ([#105](https://github.com/Vatsim-Scandinavia/events/issues/105)) ([5d64387](https://github.com/Vatsim-Scandinavia/events/commit/5d64387915bed8203921aa815c59299199751eec))
* harden the hub against the run-1 security audit's findings ([#128](https://github.com/Vatsim-Scandinavia/events/issues/128)) ([97c9f0a](https://github.com/Vatsim-Scandinavia/events/commit/97c9f0aca85ea6c62323ee4527bb44252c2d58e7)), closes [#127](https://github.com/Vatsim-Scandinavia/events/issues/127)
* keep the site header on one line on phones ([#188](https://github.com/Vatsim-Scandinavia/events/issues/188)) ([6e076ab](https://github.com/Vatsim-Scandinavia/events/commit/6e076ab09940eaa4d082aa5e3d81ffa463057cec))
* lead endorsement notes with what the position needs ([#198](https://github.com/Vatsim-Scandinavia/events/issues/198)) ([e3cc8d3](https://github.com/Vatsim-Scandinavia/events/commit/e3cc8d33b5752c1ce73761b155ef59c06b26c5d6))
* prevent duplicate role assignments ([#109](https://github.com/Vatsim-Scandinavia/events/issues/109)) ([e88d839](https://github.com/Vatsim-Scandinavia/events/commit/e88d83923e86012317199e7949f8e717f0553eef))
* put the shared controls on the 4-point grid, with touch targets ([#196](https://github.com/Vatsim-Scandinavia/events/issues/196)) ([281db98](https://github.com/Vatsim-Scandinavia/events/commit/281db98fc2cf9b1f4c41c05a7ecb186f2025c59c))
* reach Control Center when its URL is entered with /api ([#144](https://github.com/Vatsim-Scandinavia/events/issues/144)) ([49a5322](https://github.com/Vatsim-Scandinavia/events/commit/49a53229377063f059db13d133b3ad6e07f90dbb))
* refocus a moved timeline span from its ref instead of an effect ([#116](https://github.com/Vatsim-Scandinavia/events/issues/116)) ([535ad60](https://github.com/Vatsim-Scandinavia/events/commit/535ad60fac43aaac481c45681805478798edf460))
* rely on APP_ENV=local alone for dev sign-in, and default to production ([371067b](https://github.com/Vatsim-Scandinavia/events/commit/371067b6d4e0dcfcc5fede93cffa44e2158cbe22))
* reword the positions legend on the show interest card ([#169](https://github.com/Vatsim-Scandinavia/events/issues/169)) ([4c03398](https://github.com/Vatsim-Scandinavia/events/commit/4c03398f02925c444ce0de5d31c9d318fcffed0a))
* run queued jobs with a queue worker in the Compose setup ([#142](https://github.com/Vatsim-Scandinavia/events/issues/142)) ([17cc1cc](https://github.com/Vatsim-Scandinavia/events/commit/17cc1cc3a00f63c56f215753763a565e03ce27c8))
* run the Hub on MySQL and PostgreSQL, tested in CI ([#167](https://github.com/Vatsim-Scandinavia/events/issues/167)) ([bae7c2c](https://github.com/Vatsim-Scandinavia/events/commit/bae7c2cfccac0be43ecf50bdb082b791ba5415b1))
* say what's wrong with an Integration field in words staff understand ([#164](https://github.com/Vatsim-Scandinavia/events/issues/164)) ([b69cdcf](https://github.com/Vatsim-Scandinavia/events/commit/b69cdcff7f731b5f6870d05b77b724b37d082ed9))
* self-host Roboto Mono for codes, callsigns and times ([#197](https://github.com/Vatsim-Scandinavia/events/issues/197)) ([45c946c](https://github.com/Vatsim-Scandinavia/events/commit/45c946cdba9830d9017b15ef517dadc9c357023a))
* send bookings to Control Center with the DISCORD source ([#170](https://github.com/Vatsim-Scandinavia/events/issues/170)) ([801b597](https://github.com/Vatsim-Scandinavia/events/commit/801b59718be04289fa1ba93e72abc8f2e09535c6))
* sign in a first-time member whose Account another session just created ([#274](https://github.com/Vatsim-Scandinavia/events/issues/274)) ([#324](https://github.com/Vatsim-Scandinavia/events/issues/324)) ([0441b19](https://github.com/Vatsim-Scandinavia/events/commit/0441b193e7ad40c9f2035080f94715848d8e30aa))
* stop listing an event once its date has ended ([#206](https://github.com/Vatsim-Scandinavia/events/issues/206)) ([ace7521](https://github.com/Vatsim-Scandinavia/events/commit/ace75213705d04cac22f21dd81946af639da356d)), closes [#204](https://github.com/Vatsim-Scandinavia/events/issues/204)
* stop old event links trapping browsers in a redirect loop ([#194](https://github.com/Vatsim-Scandinavia/events/issues/194)) ([79bfdbb](https://github.com/Vatsim-Scandinavia/events/commit/79bfdbbcfcf9194d6aaa8b334e691f7eb9d6bd51))
* stop wide tables pushing the event page off-screen on phones ([#183](https://github.com/Vatsim-Scandinavia/events/issues/183)) ([34c6fe3](https://github.com/Vatsim-Scandinavia/events/commit/34c6fe3b1c87c9840bfbf4826f1de9b44ff4bbde))
* suggest at most 20 catalogue positions while typing a callsign ([#143](https://github.com/Vatsim-Scandinavia/events/issues/143)) ([8046cf3](https://github.com/Vatsim-Scandinavia/events/commit/8046cf36865b4cfc93991b90cd972c41d3b083d0))
* tidy the admin and profile pages ([#195](https://github.com/Vatsim-Scandinavia/events/issues/195)) ([e15d124](https://github.com/Vatsim-Scandinavia/events/commit/e15d1243dcbafb36e6e21e68913d7e2e50f6d093))
* tidy the event form and keep saving in reach ([#193](https://github.com/Vatsim-Scandinavia/events/issues/193)) ([839d477](https://github.com/Vatsim-Scandinavia/events/commit/839d477c54f1701c931f3df70a63f51d1e83a44c))
* tidy the event page header, routes and When card ([#190](https://github.com/Vatsim-Scandinavia/events/issues/190)) ([f024e5e](https://github.com/Vatsim-Scandinavia/events/commit/f024e5ef98b265285f679f11a0e480bff5a3b645))
* tidy the events list and make each row a link ([#189](https://github.com/Vatsim-Scandinavia/events/issues/189)) ([79b526e](https://github.com/Vatsim-Scandinavia/events/commit/79b526efa68b25d2e0eb8b1b86c644d22d3eb5d5))
* tidy the staffing planner and fold away its how-to ([#192](https://github.com/Vatsim-Scandinavia/events/issues/192)) ([8d994cf](https://github.com/Vatsim-Scandinavia/events/commit/8d994cfc19cb3fa518b8d201e6882cfd5922e3a5))
* tighten the admin header and share one UTC check ([#202](https://github.com/Vatsim-Scandinavia/events/issues/202)) ([1427605](https://github.com/Vatsim-Scandinavia/events/commit/1427605575e479af2fd3c3a772480def223e72ed))
