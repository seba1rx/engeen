# Engeen

Opinionated SPA-oriented PHP skeleton built on [Exhaust](https://packagist.org/packages/seba1rx/exhaust) (`^1.10`) and [SessionAdmin](https://packagist.org/packages/seba1rx/sessionadmin) (`^3.1.0`).

The browser asks for views with `fetch`; the backend answers with **Commands** (inject HTML, run a script, show a dialog) that `engeen.js` executes. API and webhook routes are plain JSON.

**Requirements:** PHP >= 8.4. MySQL/MariaDB only for the routes that read data (the demo login): the app runs without a database.

---

## Installation

```bash
composer create-project seba1rx/engeen my-project   # also copies .env.example to .env
cd my-project
composer serve                  # http://localhost:8080 (php -S -t public bin/router.php)
```

The full guide is served by the app itself at **http://localhost:8080/documentation** (routing, commands, engeen.js, template engines with a live demo, sessions, security, database, tools, console, testing, production). Its sections live in `resources/engeen_templates/docs/`.

It works out of the box, **without a database**: the landing, the documentation, the login form, `/health` and `/ready` answer normally. Only what reads data needs one: the demo login answers "Database not configured" (503) until you set it up:

```bash
# edit .env: DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD, then:
php bin/engeen migrate          # additive, tracked migrations (database/migrations)
```

The document root is **`public/`**: `php -S localhost:8080` run from the project root answers 404 to everything. Use `composer serve` (or Apache/nginx pointing at `public/`).

Copied the repo by hand? `composer install`, then optionally `cp .env.example .env`. `.env` is optional; a missing `APP_ENV` counts as `production`.

---

## Directory structure

```
App/
  Controllers/      # controllers (+ Authentication/Authenticate.php: POST /login, a DEMO)
  Middlewares/      # RequireAuth (alias "auth")
  Models/           # Eloquent models
  Support/          # AuthSession: the only reader of the session's auth state
bin/
  engeen            # console: migrate, make:*, route:*, queue:*, schedule:*
  publish-assets.php# copies engeen.js + dialog drivers from vendor to public/assets/js
  seed.php          # legacy seeder (guarded: refuses production)
config/
  config.php  routes.php  console.php  constants.php  eloquent.php  templating/
database/migrations/ # Exhaust migrations
docker/ + Dockerfile # reference image, see docker/README.md
public/             # document root: index.php, assets/
resources/
  templates/ engeen_templates/ # app views, framework views
  html_curtains/    # 404, 4xx, 500 error pages; maintainance, construction (503)
storage/            # logs, cache (login throttle counters), template caches: writable by the web user
tests/              # PHPUnit
bootstrap.php       # shared by public/index.php and bin/engeen
.env.example        # copy to .env (never committed)
```

---

## Request cycle

```
public/index.php  → define APP_ROOT → bootstrap.php
bootstrap.php     → Env::load (.env, optional) → config → middleware aliases → Eloquent (only with DB_DATABASE)
                  → ErrorResponder::convertPhpErrors / withContext
                  → ini_set(session.use_strict_mode) → ExhaustSessionAdmin(secure, sameSite, trustedProxies) → activateSession()
                  → app()->onResponse(security headers)
app()->run()      → access / JWT checks → Router → route middlewares → controller → Response
```

How a request is answered depends on the route type:

| Request | `spa` route (default) | `api` / `raw` route |
|---|---|---|
| Browser GET (no `X-Requested-With`) | **always the shell**: `template_engine.default.main` (the landing). The controller is NOT run | controller runs |
| `fetch` from `engeen.js` | middlewares + controller → Commands (JSON) | controller runs |
| Error | dialog (Commands) / HTML curtain | JSON `{error, code, request_id}` / text |

Consequence: **a browser navigation to `/login` or `/start` never reaches their controllers.** The landing doubles as a public *shell*: when `location.pathname !== '/'` it requests the real view with `fetch`, so the route middlewares run on it (a 401 sends the user to `/login`). The shell lives in `public/assets/app/shell.js` (`EngeenShell.boot()`): it hands the answer to `engeen.js`, which also renders `Commands::echo()` (a whole HTML document: the view's head and body replace the shell and its scripts run once), and for a fragment view on a deep link it first loads the page that holds the container (`EngeenShell.layouts`). A page that must answer its own HTML to a browser GET (a printable invoice, an export) is a `->raw()` route returning `Response::html(...)`.

`header('Content-Type: …')` is not set globally: Exhaust sets the type of every response.

---

## Routing and middlewares

`config/routes.php`, with the aliases `get/post/put/patch/delete`:

```php
$routes->group(['middleware' => ['auth', 'credentials:App\Support\Realtime::credentialVersion', 'csrf'], 'no_store' => true], function (Route $r): void {
    $r->get('/start', [Wellcome::class, 'showStartPage'])->name('start');
});
$routes->get('/invoices/{id}/print', [Invoices::class, 'print'])->raw();   // own HTML on a browser GET
```

- **Route middlewares** implement `Exhaust\Contracts\RouteMiddlewareBlueprint` (`handle(Request, Closure $next)`) and *cut*: return a `Response` or throw an `HttpException`; the controller never runs.
  - `auth` (`App\Middlewares\RequireAuth`): redirect on navigation of raw routes, `401` for async and api.
  - `credentials:App\Support\Realtime::credentialVersion` (Exhaust's `RequireCredentialVersion`, built-in alias): ends sessions opened before the user's last password change (and, with the optional websocket on, a session replaced by a later login on another browser). It reads `User::currentCredentialVersion()`; null ends the session.
  - `csrf` (built in): non-GET requests need the session's token (`419` otherwise).
  - `throttle:max,seconds`, `token`, `hmac`, `ip`, `idempotent` (built in).
  Register app aliases in `bootstrap.php`, not in `routes.php` (`route:cache` skips `routes.php`), and keep specs as strings (closures can not be cached).
- `->noStore()` / group `'no_store' => true`: `Cache-Control: no-store, private` on the route's answers, errors included. Use it on every route with personal or sensitive data.
- `readOnlySession()` releases the session lock for read-only routes; **never on login, logout or password changes**; writes there need `sessionManager->write()`.
- An example `api` group is commented at the end of `routes.php`.

Console checks: `php bin/engeen route:check` (CI), `route:list`, `route:cache` on deploy.

`/health` (liveness) and `/ready` (readiness: database and storage; without a database configured the database check is reported as `"skipped": true`) are built in.

---

## Authentication

> **The login shipped here is a demo.** It shows how the pieces fit (throttle, credential check, session creation, credential version, dialogs, logout), not a login policy. Credential rules (user store, password policy, MFA, lockout, SSO...) differ in every real app: **implementers are expected to write their own login logic**, typically in `App\Models\User::checkCredentials()` and/or `Authenticate::verifyCredentials()`. Keep the contract below when you replace it.

- `POST /login` (`Authenticate::verifyCredentials`) reads `userEmail`/`userPassword` with **`Request::rawString()`**. Exhaust casts the payload (`"123456"` → int, `"TRUE"` → bool, `"1.50"` → float), which would alter a password.
- Passwords go through `Exhaust\Security\Password` (`hash`, `verify`, `needsRehash`): bcrypt that refuses passwords over 72 bytes instead of truncating them. Outdated hashes are upgraded at login.
- **Brute force:** `Exhaust\Security\LoginThrottle`, `LOGIN_THROTTLE_ATTEMPTS` (5) failures per email + IP in 15 minutes and `LOGIN_THROTTLE_PER_IP` (50) per IP across emails. The attempt is counted **before** the password check, and a blocked email is not checked at all (429 + `Retry-After`). Counters live in `storage/cache` (one host); several hosts need a shared store.
- **Credential version:** `users.credential_version` grows on every password change (`User::changePassword()`); the login stores it with `App\Support\Realtime::rememberCredentialVersion()`, and the `credentials:App\Support\Realtime::credentialVersion` middleware ends older sessions (with the optional websocket on, also a session replaced by a later login on another browser).
- **Contract to keep when replacing the demo:** count the attempt before checking the password, call `app()->sessionManager->createUserSession($userId)` inside a try/catch of `\Throwable` (then `terminate()` and a dialog), call `Realtime::rememberCredentialVersion()` and `Realtime::beginSession()` (and `Realtime::endSession()` before the logout's `terminate()`), answer one generic message for every failure, read secrets with `rawString()`.
- `POST /logout` calls `sessionManager->terminate()` and needs the CSRF token. `GET /logout` answers 405.
- `App\Support\AuthSession::isAuthenticated()` / `userId()` are the only readers of the session keys (`$_SESSION['sessionadmin']['isUser'|'id_user']`).
- **Client IP behind a proxy:** set `TRUSTED_PROXIES` (`request.trusted_proxies`, IPs or CIDR of your load balancer). Only then is `X-Forwarded-For` used; otherwise every user shares the proxy's IP in the throttles. IPv6 clients are grouped by /64.
- **Session cookie:** one cookie, `HttpOnly`, `SameSite=Lax` (`session.sameSite` in `config/config.php`), and `Secure` when the request is HTTPS or a proxy of `TRUSTED_PROXIES` sends `X-Forwarded-Proto: https` (`session.secure` forces it). Do not call `setcookie()` for it.

### CSRF

The shell, the login page and the starter print `{{ csrf_meta() }}` (a Twig function wrapping `Csrf::metaTag()`); `engeen.js` sends it as `X-CSRF-Token` on non-GET requests. The `csrf` middleware checks it on the authenticated area and on `POST /logout`.

`request.csrf` (the global check) is **on**: every non-GET request to an `spa` route needs the token, `POST /login` included (419 without it). It needs sessionadmin 3.0.4 or later, where a guest session keeps its token between requests. `api` and `raw` routes are not checked: their clients authenticate otherwise.

---

## Errors

- `bootstrap.php` sets up one error funnel: `ErrorResponder::convertPhpErrors()` (warnings and notices become exceptions, `@` is respected), `withContext()` (every error line carries the user id), and `addReporter()` for trackers (commented Sentry example). Do not use `reportUsing()` (deprecated) or `set_exception_handler()` for `App::run()` errors; `public/index.php` only keeps a handler while booting.
- `app()->onResponse()` adds `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy` to every answer, errors included. There is no CSP: the bundled templates and `engeen.js` use inline scripts and `eval`; write one that fits your pages. Per route, `Commands::header()`.
- `NotFound` answers async requests to unknown paths with **404** and a dialog. Browsers get the shell for unknown GETs (SPA deep links), `404.html` for other methods, `405` + `Allow` for a known path with another method. Curtains live in `resources/html_curtains/` (`{status}.html`, `4xx.html`, `500.html`; `maintainance.html` and `construction.html` for 503). `exception.show_detail` and `debug.*` are off by default.

---

## Configuration

`config/config.php` reads secrets with `env()` (see `.env.example`). Keys added for Exhaust 1.2–1.3: `routing`, `maintenance`, `headless`, `health`, `session.default_mode`, `request.legacy_null_as_empty_string`, `request.csrf`, `request.trusted_proxies`, `exception.dialog`. `config/eloquent.php` registers an event dispatcher, so model events and observers fire.

---

## Console and migrations

```bash
php bin/engeen list
php bin/engeen migrate            # additive: only runs what has not run
php bin/engeen make:migration create_orders_table
php bin/engeen make:controller Reports   # make:* write into App/
php bin/engeen tenancy:audit
```

A failing command prints one safe line and exits with 1; add `-v` for the whole error. The bootstrap prints nothing in CLI unless `ENGEEN_VERBOSE=1`.

`bin/seed.php` is legacy. It refuses `APP_ENV=production` (or unset), names the database, and needs you to type its name in a terminal.

---

## Frontend assets

`public/assets/js/engeen.js` and `drivers/` are committed; `tests/AssetsTest.php` fails when they differ from `vendor/seba1rx/exhaust/resources/js`. After `composer update` run `php bin/publish-assets.php` (it never aborts if a dependency is missing). The browser clients of the optional real-time packages are published too, into `public/assets/js/exhaust-websocket/` and `public/assets/js/tabmanager/`. Third-party frontend libraries are committed under `public/assets/libraries/` with their licenses: Bootstrap 5.0.2, SweetAlert2 11.26.26 and centrifuge-js 5.8.0 (loaded only with the websocket on) (all MIT; the swal2 driver uses options that need SweetAlert2 ≥ 11.15). Every view includes them through `resources/engeen_templates/partials/head.html.twig`, with absolute paths. No commercial theme is needed.

`engeen.js` notes: sends `X-CSRF-Token` from the meta tag (`Engeen.setCsrfToken()` to replace it), masks sensitive keys in its debug output (`Engeen.redact()`), `Engeen.executeCommands()` is async, `Engeen.request.onError(status, data)` is overridable, `Commands::script()` accumulates. Do not fire parallel requests while logging in (an in-flight request with the old session id can overwrite the new cookie).

## Real time (optional)

Off by default, and the skeleton installs and runs without either package: `seba1rx/exhaust-websocket` (server push through [Centrifugo](https://centrifugal.dev); `WEBSOCKET_ENABLED`) and `seba1rx/tabmanager` (session data per browser tab; `TABMANAGER_ENABLED`). Both are `require-dev` (for the skeleton's tests) and `suggest`: an app that turns one on moves it to `require` (`composer require seba1rx/exhaust-websocket seba1rx/tabmanager`). Then set the `WEBSOCKET_*` keys of `.env.example`, `php bin/engeen websocket:table`, `migrate`, `websocket:config` for Centrifugo, and keep `schedule:run` in cron. If Centrifugo goes down the app keeps working (publications wait in a queue, `/ready` stays 200). With the websocket on, the latest login of a user ends that user's session on other browsers. Step by step: the documentation page ("Real time") and recipe 12 of `llms.txt`. Browser check: `npx playwright test --project=realtime`.

---

## Before going to production

> **Your app starts as a copy of this skeleton, demo content included.** Left as it is, it tells any visitor what your app is built with and how, and offers screens that were never meant to hold real data. Do this in your app before publishing it:

- [ ] **Remove the documentation page.** It belongs to the framework, not to your app: it is public and shows the installed versions of exhaust and sessionadmin. Delete:
  - the two `/documentation` routes in `config/routes.php`;
  - `App/Controllers/Documentation.php`;
  - `resources/engeen_templates/landing/documentation.html.twig` and the folders `resources/engeen_templates/docs/` and `resources/engeen_templates/demos/`;
  - the "Documentation" link in `resources/engeen_templates/partials/public_nav.html.twig`;
  - the `engine_demo` entry of `layouts` in `public/assets/app/shell.js`;
  - in `tests/`, what uses that page:
    - `tests/WithoutDatabaseTest.php`: take `/documentation` out of the list of public pages;
    - `tests/e2e/no-db.spec.ts`: delete the tests of the documentation and its engine demo; expect only `Login` in the nav; in the toast test, open `/` instead and drop the check on `#controllers`;
    - `tests/e2e/flow.spec.ts`: delete the test `documentation route renders`.
- [ ] **Remove or protect `/users/{id}/edit`.** It is a demo that only checks that someone is logged in: any user can open any id. Before it shows real data, compare the id with `AuthSession::userId()` or check a permission, and throw `ForbiddenHttpException` otherwise. Do the same in every route that takes an id. If you remove it, also take it out of `tests/Security/ProtectedRoutesTest.php` (the path in `protectedPaths()` and the test of a user that does not exist) and out of the list of fragment views in `tests/e2e/flow.spec.ts`.
- [ ] **Delete `bin/seed.php`.** It creates a demo account whose password is public.
- [ ] **Replace the landing page** and the app data in `config/config.php` (`website`). If you change its heading, update the test `base route renders the landing` in `tests/e2e/flow.spec.ts` and `tests/e2e/no-db.spec.ts` (they look for `Your landing page`).
- [ ] **Delete the "Demo login" note** under the form in `resources/engeen_templates/login/login.html.twig`: it tells visitors the app is built on a skeleton.
- [ ] **Run in production mode:** `APP_ENV=production`, with `debug.*` and `exception.show_detail` set to `false`.
- [ ] **Serve only `public/`** over HTTPS. Behind a proxy that terminates TLS, set `TRUSTED_PROXIES` so the session cookie gets `Secure`.
- [ ] **Hide the PHP version:** `expose_php = Off` in `php.ini` (removes the `X-Powered-By` header).
- [ ] **Consider a `Content-Security-Policy` header** (`app()->onResponse()` in `bootstrap.php`). The skeleton does not send one. `engeen.js` runs server commands with `eval` and the templates have inline scripts, so test the policy in a browser.
- [ ] **Decide who may reach `/health` and `/ready`:** restrict them in your web server, or turn them off in `config/config.php` (`health.enabled`). If you turn them off, delete `test_health_is_alive_and_json` and `test_ready_checks_the_database` from `tests/ConsoleAndHealthTest.php`, take `/health` out of the paths in `tests/CleanInstallTest.php` and delete the `/ready` test in `tests/e2e/flow.spec.ts`.

## Tests

```bash
composer test        # phpunit --display-warnings
npm install && npx playwright install chromium && npx playwright test   # the app in Chromium (tests/e2e): routes, flows, console errors, missing assets
```

The HTTP tests start `php -S` and use curl, with a MySQL database named **`engeen_test`** whose tables they DROP and migrate again (`TEST_DB_HOST/USERNAME/PASSWORD`, default `127.0.0.1`, `root`, `password`). They refuse any other database name. `CleanInstallTest` runs `composer create-project` from a local copy (needs network; `SKIP_CLEAN_INSTALL=1` skips it). Xdebug loaded twice prints "Cannot load Xdebug": it is an environment problem.

The browser suite starts the app with `php -S -t public bin/router.php` against `engeen_test`. Any JS error, `console.error` or failed asset fails a test; without MySQL the tests that need it are **skipped = not verified**.

---

## Docker

See `docker/README.md`.

## AI-assisted development

[`llms.txt`](llms.txt) is the guide for coding agents. The engine's is [`vendor/seba1rx/exhaust/llms.txt`](vendor/seba1rx/exhaust/llms.txt). Upgrading an existing app: [UPGRADE.md](UPGRADE.md).
