# Changelog

## 1.6.2 (2026-12-30)

### Fixed

- With the websocket on, a tab whose session the server ended (a logout in another tab, a login on another browser) shows "signed out" in the real time card instead of "offline".
- `tests/e2e/get-centrifugo.sh` downloads the Centrifugo binary for Linux and macOS on amd64 and arm64 (others: a clear message), checks the checksum with `shasum` where `sha256sum` is missing, and replaces a binary that is not the pinned version instead of trusting any file already there.

## 1.6.1 (2026-12-30)

Requires `seba1rx/tabmanager` ^1.4 when tabmanager is used (`require-dev` and `suggest`).

### Changed — check when upgrading

- `bootstrap.php` defines `TABMANAGER_ENDPOINTS` = `false` before the autoloader: tabmanager's own `/tabmanager/*` endpoints, which Composer's autoloader answered with a native PHP session outside the app's session and middlewares, are off. The app's `/tabs/*` routes are unchanged. Nothing changes for an app that does not install tabmanager.

## 1.6.0 (2026-12-29)

Requires `seba1rx/exhaust` ^1.10. Optional: `seba1rx/exhaust-websocket` ^1.1.1 and `seba1rx/tabmanager` ^1.3 (`suggest`, and `require-dev` for the skeleton's own tests).

### Added

- Optional real time, off by default (`config/config.php` `websocket`, `WEBSOCKET_*` in `.env.example`): server push through Centrifugo with `seba1rx/exhaust-websocket`. When on: the package's services, `/ready` check (informative) and publication after the response; `/centrifugo/*` and `/websocket/ticket`; the device lease at login and logout; `websocket:maintain|table|config|metrics` and `websocket:maintain` in the schedule; on the start page, the client, its connection status and a demo button whose notification comes back as a toast (`POST /realtime/notify`). If Centrifugo is down the app keeps working. All in `App\Support\Realtime`.
- Optional per-tab session data, off by default (`tabmanager`, `TABMANAGER_*`): `seba1rx/tabmanager` on the app session (`/tabs/*`, client in `partials/head.html.twig`, cleanup after `TABMANAGER_CLEANUP_SECONDS`). With the websocket on too, a connected tab is never cleaned up (also when hidden) and a removed tab is told at once. A tab left without data because the session itself ended (a logout in another tab, an expired session) says "Your session ended" and offers to sign in, not that it lost its data (`/tabs/tab-status` answers `authenticated`).
- A switch on with its package, the database or a key missing stops the boot with a message that says what to install or set (CLI: one line, exit code 1).
- `php bin/publish-assets.php` also publishes the browser clients of the optional packages when installed; centrifuge-js 5.8.0 is committed under `public/assets/libraries/`.
- Documentation page section "Real time (optional)" and recipe 12 in `llms.txt`.
- From exhaust 1.10: `app()->onTerminate()` (runs after the response is sent) and `engeen.js` sends `X-TabManager-TabId` when tabmanager is on the page (`public/assets/js/engeen.js` republished).

### Fixed

- From exhaust 1.9.1: a request without `showLoading` could close the loading dialog of another request.

### Changed — check when upgrading

- From exhaust 1.9.1: `Engeen.executeCommands(response, allowed)` no longer closes the loading dialog unless its third argument is `true`. Code that calls it by hand and relied on the dialog closing must pass `true`.
- The `credentials` middleware of the authenticated area is `credentials:App\Support\Realtime::credentialVersion` (was `App\Models\User::currentCredentialVersion`), and the login stores the version with `Realtime::rememberCredentialVersion()`. With the websocket off the behavior is the same.
- The old, unused `websocket` block of `config/config.php` (`library`, `service_ip`, `service_port`, `service_url`, `service_protocol`) is replaced by the new one.
- A failure while creating the user session at login (any exception, not only `SessionAdminException`/`SessionReopenException`) now ends the half-made session and answers the "Could not log in" dialog.
- With the websocket on, the latest login of a user ends that user's session on other browsers (one device per user, a rule of the package).

## 1.5.2 (2026-12-27)

### Fixed

- `App\Models\Person` could not be saved through Eloquent: `$dateFormat = 'U'` wrote a Unix number into the `timestamp` columns and into `birth_date`, and MySQL rejected it (`1292 Incorrect datetime value`).

## 1.5.1 (2026-12-17)

Requires `seba1rx/exhaust` ^1.9.0.

### Fixed

- From exhaust 1.9.0: a queued job that left a database transaction open kept the retry and the following jobs from ever being committed.

### Added

- From exhaust 1.9.0: `queue:work --fresh-connection` (a new database session for every job) and `Tenant::resync()`.
- `llms.txt`: optional recipe for several companies in one app (tenancy).

### Changed — check when upgrading

- From exhaust 1.9.0: a job that returns with a transaction still open now fails and is retried. The skeleton has no jobs.

## 1.5.0 (2026-12-17)

Requires `seba1rx/exhaust` ^1.8.0 and `seba1rx/sessionadmin` ^3.1.0.

### Security

- From exhaust 1.8.0: with tenancy, a `ScopedViaParent` parent with a **text** key let one tenant write under another tenant's parent. The skeleton has no such models.
- From exhaust 1.6.0: with tenancy, a bulk update or delete on a child table (`ScopedViaParent`) could reach another tenant's rows with `orWhereNot()` or an OR inside `whereRaw()`, and a custom pivot model (`using()`) could write a row for another owner.
- From exhaust 1.7.0: `Commands::assignValue()` ran its value as JavaScript, so user text with a quote executed code in the browser. `public/assets/js/engeen.js` now assigns it as data.
- From sessionadmin 3.1.0: the IP check did nothing for IPv4 clients reported as IPv6 (`::ffff:a.b.c.d`).

### Fixed

- Under Apache (mod_php), login, logout and reopening a released session sent more than one session cookie (sessionadmin 3.0.6, exhaust 1.6.1).
- From exhaust 1.6.0: `belongsToMany` between tenant models, and from a tenant model to a child model, threw on `attach`/`detach`.

### Added

- README and `llms.txt`: what to remove or change before publishing an app built from the skeleton (documentation page, demo routes, seed account, headers).
- From exhaust 1.6.0: `Tenant::resolveUsing()` and `Tenant::table()`.
- From exhaust 1.8.0: `request.text_fields` (in `config/config.php`, empty), `LoginThrottle(maxPerIdentifier: …)` and `clearIdentifier()`, and `Exhaust\Cache\DatabaseCache`.
- From exhaust 1.7.0: `Engeen.executeCommands(response, allowed)` limits the commands that may run, for push channels. It filters names only: `html` and `toast` still render HTML, so user values in them must be escaped on the server. (The exhaust 1.7.0 notes say the list keeps a publisher from running code; with `html` or `toast` in it, it does not.)
- From sessionadmin 3.1.0: `ipOctetsToCheck = 0` compares only the User-Agent.

### Changed — check when upgrading

- `bin/seed.php` creates a fictitious account: `demo@example.com`, password `engeen`.
- From exhaust 1.6.0: `newPivotStatement()` of a tenant model's `belongsToMany`/`morphToMany` requires an owning model of the current tenant.
- From exhaust 1.8.0: with tenancy, an integer parent key only accepts integers and digit strings, and a parent model with a text key must declare `$keyType = 'string'`.
- From exhaust 1.7.0: a name given to `assignValue` that is not a dotted identifier (`items[0]`, an expression) is refused with a console error.
- From sessionadmin 3.1.0: a session opened from an IPv4-mapped or `::`-compressed IPv6 address ends once after the update.

## 1.4.0 (2026-12-08)

Requires `seba1rx/exhaust` ^1.5.1.

### Security

- `throttle` and `idempotent`/`idempotent-replay` work on routes declared without `->name()` (exhaust 1.5.1): such a route had a new random name on every request, so it was never limited and a repeated idempotency key ran the operation again.

### Added

- `API_PREFIXES` (`request.api_prefixes`): no session under those paths and their errors, 404 and 405 included, are JSON.
- `DB_TIMEZONE`: time zone of the database session (unset keeps the server's).
- Documentation and `llms.txt`: the `Request` methods, the HTTP exceptions, `error_code`, `idempotent-replay`, middleware arguments, Twig with Eloquent models and MySQL triggers.

### Changed

- From exhaust 1.5.0: idempotency keys carry the tenant, logged traces and database errors have no values, XML bodies are masked in the HTTP client log, the dialog of an expired page offers to reload, and `route:check` fails on a middleware that can not be built.

## 1.3.1 (2026-12-06)

### Security

- Requires `seba1rx/exhaust` ^1.4.1, which allows PHPMailer 7.4. Every PHPMailer 6.x release is affected by the advisories published on 2026-12-04 (header injection, STARTTLS buffer, IDN address injection, attachment names, `html2text()` ReDoS), fixed only in 7.4.0; with exhaust 1.4.0 Composer refused to install a fresh project. `composer update` installs PHPMailer 7.4.1.
## 1.3.0 (2026-12-03)

### Security

- `request.csrf` is **on**: every non-GET request to an SPA route needs the CSRF token, `POST /login` included (419 without it). Before, the login form carried no token because sessionadmin 3.0.3 emptied guest sessions; 3.0.4 keeps them.
- The CSRF token is rotated at login (`Csrf::rotate()` in `Authenticate`): a token seen before logging in does not work for the logged-in session.

### Changed

- Requires `seba1rx/exhaust` ^1.4.0 and `seba1rx/sessionadmin` ^3.0.5: working tools (`DomTool`, `ZipTool`, `TextFileTool`, `MailerWrapper`), `Commands::toast()` with toasts that stay on screen, maintenance pages with Twig, a safe `MinifyTool`, no database connection on requests that do not use it (the server log no longer shows `PDO E ... Connection refused` without a database), and `/ready` that reports a skipped database check.
- The `credentials` middleware is exhaust's built-in alias: `'credentials:App\Models\User::currentCredentialVersion'` in `config/routes.php`. `App\Middlewares\RequireCurrentCredentials` and its alias in `bootstrap.php` are gone.
- `engeen.js` (exhaust 1.4.0) renders the `echo` command: `shell.js` no longer has its own `renderDocument`.
- The session cookie options live in `config/config.php` (`session.secure`, `session.sameSite`) and reach `ExhaustSessionAdmin` from `bootstrap.php` with `TRUSTED_PROXIES`: behind a load balancer that terminates TLS the cookie gets `Secure` from `X-Forwarded-Proto: https`.
- The documentation shows `Commands::toast()` (no `setTimeout` workaround), working maintenance mode, the readiness check outcomes, and the current `CastingTool`/`MinifyTool` results.
- Works out of the box without a database or `.env`: `bootstrap.php` no longer requires `DB_*`, Eloquent boots only with `DB_DATABASE`, and `composer serve` no longer refuses to start without `.env`. The demo login answers 503 "Database not configured" (or "Service unavailable" when the server is unreachable) instead of a 500. New `App\Support\Database::isConfigured()`.
- `composer serve` and `bin/router.php`: the document root is `public/`.
- The landing no longer has a "Home" link (it is the home page).
- `/documentation` is served by `App\Controllers\Documentation` instead of `Exhaust\Controllers\Manager`.
- Reload or deep link on a fragment view (`/profile`, `/users/{id}/edit`): the shell loads the page that holds the container first (`EngeenShell.layouts`).
- Twig recompiles edited templates when `APP_ENV` is not `production` (`auto_reload` in `config/templating/twig.php`); before, an edited view kept showing the old version until `storage/templates_compile/` was emptied.

### Fixed

- The interface was broken in the browser: the links of the landing did nothing, and `/login` and `/documentation` kept showing the landing. Two causes: Bootstrap and SweetAlert2 were never in the repository (`Swal is not defined`), and `engeen.js` does not handle the `echo` command that full-page views send. Bootstrap 5.0.2 and SweetAlert2 11.26.26 (MIT) are now committed under `public/assets/libraries/`, and `engeen.js` (exhaust 1.4.0) renders `echo`.
- The login, documentation, start and profile views no longer need the commercial admin theme (`assets/tpl/`, never shipped): plain Bootstrap, one shared head (`partials/head.html.twig`) with absolute paths.
- The "Logged in!" dialog never showed: it was opened with `Swal.fire()` in a `script` command, and `engeen.js` closes the dialog layer after a response without a `dialog` command, so it closed at once and redirected. It is now a `dialog` command with a 1 second timer and a Continue button, and the login goes to `/start` however the dialog is closed (timer, button, Enter, Escape): the SweetAlert2 driver of exhaust 1.4.0 runs the timer callback on every close that no button callback handles.
- A second submit of the login while the first one ran, or during the success dialog, used the CSRF token that the login rotates and answered 419. The form sends one login at a time and is disabled after success.
- Inside the app, a 401 (a guest, or a session ended because the password changed elsewhere) showed a dialog whose Ok went nowhere: the user stayed on a page that was no longer theirs. The dialog now has a "Log in" button and a timer that both go to `/login`, so Escape does too (`App\Support\UnauthorizedLeadsToLogin`, an `onResponse` hook in `bootstrap.php`). Only routes guarded by `auth` or `credentials` are affected: the "Wrong credentials" dialog of the login keeps the form and what the user typed, and JSON answers without a dialog are not touched.
- Escape on the "Session terminated" dialog closed it without going to `/login`; it now has a timer whose callback goes there.
- A logged-in user who opened `/login` saw the form; they go to `/start` now.
- `/users/{id}/edit` answered 200 "edit 0" for `/users/abc/edit`: an id that is not a positive integer, or a user that does not exist, is a 404.
- The 404 dialog and page title read "Not found" while the HTTP errors of exhaust read "Not Found": both use the reason phrase now.
- Security: `/users/{id}/edit` and the start page dumped `app()` / the request as JSON in the HTML. `App::$conf` is public, so a logged-in user received the database and mail passwords. The views no longer receive them.

### Added

- Full documentation at `/documentation` (`App\Controllers\Documentation`, one partial per section in `resources/engeen_templates/docs/`): quick start, request flow, routing, controllers and commands, engeen.js and the shell, template engines (with a live demo of Twig, Blade, Smarty, Plates and Piston), sessions with sessionadmin, security, database, configuration, errors, console/queues/scheduler, tools (`StringTool`, `CastingTool`, `MinifyTool`, cache, logging, encryption, HTTP client, mail), testing and production. `DomTool`, `ZipTool`, `TextFileTool` and `MailerWrapper` are documented with examples (they work since exhaust 1.3.2).
- The template engine demos (`resources/engeen_templates/demos/`) use each engine's real syntax (they were identical static HTML); the Blade one is now `demo.blade.php`, which Blade can find.
- `tests/e2e/no-db.spec.ts` (Playwright project `no-db`, needs no MySQL).
- e2e tests: double submit of the login, the guest CSRF token refused after login (419), login throttling (429) and `/ready` with the database.
- `tests/WithoutDatabaseTest.php` (runs without MySQL) and the Playwright e2e suite (`tests/e2e/`).

## 1.2.0 (2026-12-02)

Adopts `seba1rx/exhaust` 1.3. Apps created from 1.1.0 keep their own copies of the files below: see [UPGRADE.md](UPGRADE.md), section "1.1 → 1.2".

### Security

- Login (still a DEMO, see README): passwords through `Exhaust\Security\Password` (refuses > 72 bytes instead of letting bcrypt truncate them; outdated hashes are upgraded at login), read with `Request::rawString()`, and brute force limited by `LoginThrottle` per email + IP (5 in 15 min) and per IP (50), counted before the password check. Replaces `throttle:5,60` on the route.
- Credential version: `users.credential_version` (new migration) and the `credentials` middleware end the sessions opened before a password change (`User::changePassword()`).
- CSRF: `{{ csrf_meta() }}` in the shell, login and starter; the `csrf` middleware on the authenticated area and on `POST /logout` (419 without the token). `request.csrf` stays off: see Known issues.
- `no_store` on the authenticated area; `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` on every answer (`app()->onResponse()`).
- `request.trusted_proxies` (`TRUSTED_PROXIES`): the client IP of throttles and logs comes from `X-Forwarded-For` only behind your proxies.

### Changed

- `composer.json`: `seba1rx/exhaust ^1.3`.
- Authenticated routes are one group: `['middleware' => ['auth', 'credentials', 'csrf'], 'no_store' => true]`.
- Errors: `ErrorResponder::convertPhpErrors()` (warnings become exceptions), `withContext()` (user id on every error line), `addReporter()` example. `public/index.php` keeps an exception handler only while booting.
- `config/eloquent.php` registers an event dispatcher: model events and observers fire now.
- `make:controller|model|job|command|middleware` are enabled again (exhaust 1.3 writes into `App/`); `tenancy:audit` needs no `--path`.
- `public/assets/js` republished from exhaust 1.3 (CSRF header, redacted debug output).
- README and `llms.txt`: recipe for a `->raw()` route that answers its own HTML (a browser GET never reaches an `spa` controller), CSRF, credential version, login contract.

### Removed

- `App\Support\RawInput`: use `Request::rawString()` / `input()`.

### Known issues (exhaust 1.3.0 / sessionadmin 3.0.3)

- sessionadmin empties a guest's `$_SESSION` on every request, so a guest never keeps a CSRF token: with `request.csrf => true` `POST /login` always answers 419. The global check stays off; the login is not reachable cross-site anyway (spa routes need `X-Requested-With`).
- `maintenanceResponse()`/`constructionResponse()` still fail with Twig (absolute template path).


## 1.1.0 (2026-12-01)

Moves the skeleton to `seba1rx/exhaust` 1.2.1 and `seba1rx/sessionadmin` 3.0.3 and fixes security flaws of 1.0.x. **Apps created from 1.0.x keep their own copies of the files below: `composer update` does not fix them. See [UPGRADE.md](UPGRADE.md).**

### Security

- **Documented: the login is a demo.** README and llms.txt state that the shipped login only demonstrates the integration and that implementers must provide their own credential logic.
- **The demo login ignored the credential check.** `Authenticate::verifyCredentials()` treated `is_ok = true, data = false` (wrong credentials) as success and answered "Logged in!" (fine for a demo, unsafe when copied into a real app). It now requires a user, uses one message for every failure, verifies a dummy hash for unknown emails, requires string fields read from `rawBody()` (the payload cast turned `"123456"` into int and `"TRUE"` into bool) and answers a dialog instead of a 500 when `createUserSession()` throws.
- **Logout did not log out** (it only set a flag) and was a GET (CSRF). It is now `POST /logout` and calls `sessionManager->terminate()`.
- **Guards did not guard.** `Authentication` sent a `Location` header and let the controller run (protected content went in the body); `XHRAuthentication` answered `{}`. Replaced by the `RequireAuth` route middleware (alias `auth`): it cuts, with a redirect on navigation of raw/api routes and 401 otherwise.
- **Guards read keys nobody wrote.** `$_SESSION['isUser']`/`['user_id']` never existed (sessionadmin writes `$_SESSION['sessionadmin']['isUser'|'id_user']`). `App\Support\AuthSession` is now the single reader.
- `throttle` on `POST /login`; `exception.show_detail`, `debug.frontend` and `debug.database` are off; DB credentials come from `.env`.
- `session.use_strict_mode=1` and `SameSite=Lax` are set before `activateSession()`.
- Requires sessionadmin 3.0.3 (fixes session fixation at login, logout that did not log out, and a logout race).

### Added

- `bin/engeen` console and `config/console.php`; `database/migrations` (additive core migration).
- `.env.example`, `Env::load` with required variables; `Dockerfile` and `docker/`.
- `resources/html_curtains/`: `404`, `4xx`, `500`, `maintainance`, `construction`.
- Config keys: `routing`, `maintenance`, `headless`, `health`, `session.default_mode`, `request.legacy_null_as_empty_string`, `exception.dialog`.
- Tests: HTTP security tests (`php -S` + curl, database `engeen_test`), cookie tests, console/health, assets drift, clean `create-project`.
- Commented `api` route group example.

### Changed

- `composer.json`: `exhaust ^1.2.1`, explicit `sessionadmin ^3.0.3`, `minimum-stability: stable`.
- `public/index.php`: no global `Content-Type`; `APP_ROOT = dirname(__DIR__)`. `constants.php` and `config/templating/*` use `Exhaust\Support\Paths`.
- `NotFound` answers a 404 dialog. Routes use the `get/post` aliases.
- The landing is a public shell that loads the requested view by `fetch` (a browser GET on a spa route never reaches its controller in exhaust).
- `bin/seed.php` refuses production and asks for the database name. `bin/publish-assets.php` is standalone and never aborts.
- `public/assets/js` republished from exhaust 1.2.1.
- `make:controller|model|job|command|middleware` disabled (pending in exhaust: they write to `app/`).
- README and llms.txt rewritten.

### Removed

- `App\Middlewares\Authentication`, `XHRAuthentication`; the middleware loop in `Controller::__construct`; `GET /logout`.
- `bin/migrate.php` and `Database/Migration.php` (dropped every table on each run): use `php bin/engeen migrate`.

### Known issues (exhaust 1.2.1)

- `maintenanceResponse()`/`constructionResponse()` fail with Twig (absolute template path).
- Parallel requests during login can overwrite the new session cookie.

## 1.0.1, 1.0.0

Initial releases.
