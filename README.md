# Engeen

Opinionated SPA-oriented PHP skeleton built on [Exhaust](https://packagist.org/packages/seba1rx/exhaust) (`^1.3`) and [SessionAdmin](https://packagist.org/packages/seba1rx/sessionadmin) (`^3.0.3`).

The browser asks for views with `fetch`; the backend answers with **Commands** (inject HTML, run a script, show a dialog) that `engeen.js` executes. API and webhook routes are plain JSON.

**Requirements:** PHP >= 8.4, MySQL/MariaDB.

---

## Installation

```bash
composer create-project seba1rx/engeen my-project   # also copies .env.example to .env
cd my-project
# edit .env (DB_*), then:
php bin/engeen migrate          # additive, tracked migrations (database/migrations)
php -S 127.0.0.1:8000 -t public # any router script that serves existing files, or Apache/nginx on public/
```

Copied the repo by hand? `composer install`, `cp .env.example .env`.

The app refuses to boot without `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` and lists what is missing. A missing `APP_ENV` counts as `production`.

---

## Directory structure

```
App/
  Controllers/      # controllers (+ Authentication/Authenticate.php: POST /login, a DEMO)
  Middlewares/      # RequireAuth (alias "auth"), RequireCurrentCredentials (alias "credentials")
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
bootstrap.php     → Env::load (.env) → config → middleware aliases → Eloquent (with event dispatcher)
                  → ErrorResponder::convertPhpErrors / withContext
                  → ini_set(session.use_strict_mode, session.cookie_samesite=Lax) → activateSession()
                  → app()->onResponse(security headers)
app()->run()      → access / JWT checks → Router → route middlewares → controller → Response
```

How a request is answered depends on the route type:

| Request | `spa` route (default) | `api` / `raw` route |
|---|---|---|
| Browser GET (no `X-Requested-With`) | **always the shell**: `template_engine.default.main` (the landing). The controller is NOT run | controller runs |
| `fetch` from `engeen.js` | middlewares + controller → Commands (JSON) | controller runs |
| Error | dialog (Commands) / HTML curtain | JSON `{error, code, request_id}` / text |

Consequence: **a browser navigation to `/login` or `/start` never reaches their controllers.** The landing doubles as a public *shell*: when `location.pathname !== '/'` it requests the real view with `fetch`, so the route middlewares run on it (a 401 sends the user to `/login`). A page that must answer its own HTML to a browser GET (a printable invoice, an export) is a `->raw()` route returning `Response::html(...)`.

`header('Content-Type: …')` is not set globally: Exhaust sets the type of every response.

---

## Routing and middlewares

`config/routes.php`, with the aliases `get/post/put/patch/delete`:

```php
$routes->group(['middleware' => ['auth', 'credentials', 'csrf'], 'no_store' => true], function (Route $r): void {
    $r->get('/start', [Wellcome::class, 'showStartPage'])->name('start');
});
$routes->get('/invoices/{id}/print', [Invoices::class, 'print'])->raw();   // own HTML on a browser GET
```

- **Route middlewares** implement `Exhaust\Contracts\RouteMiddlewareBlueprint` (`handle(Request, Closure $next)`) and *cut*: return a `Response` or throw an `HttpException`; the controller never runs.
  - `auth` (`App\Middlewares\RequireAuth`): redirect on navigation of raw routes, `401` for async and api.
  - `credentials` (`RequireCurrentCredentials`, wraps Exhaust's `RequireCredentialVersion`): ends sessions opened before the user's last password change.
  - `csrf` (built in): non-GET requests need the session's token (`419` otherwise).
  - `throttle:max,seconds`, `token`, `hmac`, `ip`, `idempotent` (built in).
  Register app aliases in `bootstrap.php`, not in `routes.php` (`route:cache` skips `routes.php`), and keep specs as strings (closures can not be cached).
- `->noStore()` / group `'no_store' => true`: `Cache-Control: no-store, private` on the route's answers, errors included. Use it on every route with personal or sensitive data.
- `readOnlySession()` releases the session lock for read-only routes; **never on login, logout or password changes**; writes there need `sessionManager->write()`.
- An example `api` group is commented at the end of `routes.php`.

Console checks: `php bin/engeen route:check` (CI), `route:list`, `route:cache` on deploy.

`/health` (liveness) and `/ready` (DB check) are built in.

---

## Authentication

> **The login shipped here is a demo.** It shows how the pieces fit (throttle, credential check, session creation, credential version, dialogs, logout), not a login policy. Credential rules (user store, password policy, MFA, lockout, SSO...) differ in every real app: **implementers are expected to write their own login logic**, typically in `App\Models\User::checkCredentials()` and/or `Authenticate::verifyCredentials()`. Keep the contract below when you replace it.

- `POST /login` (`Authenticate::verifyCredentials`) reads `userEmail`/`userPassword` with **`Request::rawString()`**. Exhaust casts the payload (`"123456"` → int, `"TRUE"` → bool, `"1.50"` → float), which would alter a password.
- Passwords go through `Exhaust\Security\Password` (`hash`, `verify`, `needsRehash`): bcrypt that refuses passwords over 72 bytes instead of truncating them. Outdated hashes are upgraded at login.
- **Brute force:** `Exhaust\Security\LoginThrottle`, `LOGIN_THROTTLE_ATTEMPTS` (5) failures per email + IP in 15 minutes and `LOGIN_THROTTLE_PER_IP` (50) per IP across emails. The attempt is counted **before** the password check, and a blocked email is not checked at all (429 + `Retry-After`). Counters live in `storage/cache` (one host); several hosts need a shared store.
- **Credential version:** `users.credential_version` grows on every password change (`User::changePassword()`); the login stores it with `CredentialVersion::remember()`, and the `credentials` middleware ends older sessions.
- **Contract to keep when replacing the demo:** count the attempt before checking the password, call `app()->sessionManager->createUserSession($userId)` inside a try/catch of `SessionAdminException`/`SessionReopenException` (then `terminate()` and a dialog), call `CredentialVersion::remember()`, answer one generic message for every failure, read secrets with `rawString()`.
- `POST /logout` calls `sessionManager->terminate()` and needs the CSRF token. `GET /logout` answers 405.
- `App\Support\AuthSession::isAuthenticated()` / `userId()` are the only readers of the session keys (`$_SESSION['sessionadmin']['isUser'|'id_user']`).
- **Client IP behind a proxy:** set `TRUSTED_PROXIES` (`request.trusted_proxies`, IPs or CIDR of your load balancer). Only then is `X-Forwarded-For` used; otherwise every user shares the proxy's IP in the throttles. IPv6 clients are grouped by /64.
- **Session cookie:** one cookie, `HttpOnly`, `SameSite=Lax`, and `Secure` when `$_SERVER['HTTPS']` is set. Behind TLS termination make the web server set `HTTPS=on`. Do not call `setcookie()` for it.

### CSRF

The shell, the login page and the starter print `{{ csrf_meta() }}` (a Twig function wrapping `Csrf::metaTag()`); `engeen.js` sends it as `X-CSRF-Token` on non-GET requests. The `csrf` middleware checks it on the authenticated area and on `POST /logout`.

`request.csrf` (the global check) is **off**: sessionadmin 3.0.3 empties a guest's `$_SESSION` on every request, so a guest never keeps a token and `POST /login` would always answer 419. `POST /login` is still not reachable from another site: an `spa` route only reaches its controller with `X-Requested-With`, which a cross-site page can only send after a CORS preflight that is never granted. Turn `request.csrf` on when guest sessions keep the token.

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

`public/assets/js/engeen.js` and `drivers/` are committed; `tests/AssetsTest.php` fails when they differ from `vendor/seba1rx/exhaust/resources/js`. After `composer update` run `php bin/publish-assets.php` (it never aborts if a dependency is missing). jQuery, the admin theme, SweetAlert2 and Icomoon are third-party and not published.

`engeen.js` notes: sends `X-CSRF-Token` from the meta tag (`Engeen.setCsrfToken()` to replace it), masks sensitive keys in its debug output (`Engeen.redact()`), `Engeen.executeCommands()` is async, `Engeen.request.onError(status, data)` is overridable, `Commands::script()` accumulates. Do not fire parallel requests while logging in (an in-flight request with the old session id can overwrite the new cookie).

---

## Tests

```bash
composer test        # phpunit --display-warnings
```

The HTTP tests start `php -S` and use curl, with a MySQL database named **`engeen_test`** whose tables they DROP and migrate again (`TEST_DB_HOST/USERNAME/PASSWORD`, default `127.0.0.1`, `root`, `password`). They refuse any other database name. `CleanInstallTest` runs `composer create-project` from a local copy (needs network; `SKIP_CLEAN_INSTALL=1` skips it). Xdebug loaded twice prints "Cannot load Xdebug": it is an environment problem.

---

## Docker

See `docker/README.md`.

## AI-assisted development

[`llms.txt`](llms.txt) is the guide for coding agents. The engine's is [`vendor/seba1rx/exhaust/llms.txt`](vendor/seba1rx/exhaust/llms.txt). Upgrading an existing app: [UPGRADE.md](UPGRADE.md).
