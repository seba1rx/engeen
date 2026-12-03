# Changelog

## 1.2.0 (unreleased)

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
