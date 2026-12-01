# Engeen

Opinionated SPA-oriented PHP skeleton built on [Exhaust](https://packagist.org/packages/seba1rx/exhaust) (`^1.2.1`) and [SessionAdmin](https://packagist.org/packages/seba1rx/sessionadmin) (`^3.0.3`).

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
  Controllers/      # controllers (+ Authentication/Authenticate.php: POST /login)
  Middlewares/      # route middlewares (RequireAuth, alias "auth")
  Models/           # Eloquent models
  Support/          # AuthSession (the only reader of the session), RawInput
bin/
  engeen            # console: migrate, route:*, make:migration, queue:*, schedule:*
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
storage/            # logs, cache (throttle counters), template caches: writable by the web user
tests/              # PHPUnit
bootstrap.php       # shared by public/index.php and bin/engeen
.env.example        # copy to .env (never committed)
```

---

## Request cycle

```
public/index.php  → define APP_ROOT → bootstrap.php
bootstrap.php     → Env::load (.env) → config → Pipeline alias "auth" → Eloquent
                  → ini_set(session.use_strict_mode, session.cookie_samesite=Lax) → activateSession()
app()->run()      → remote address / JWT checks → Router → route middlewares → controller → Response
```

How a request is answered depends on the route type:

| Request | `spa` route (default) | `api` / `raw` route |
|---|---|---|
| Browser GET (no `X-Requested-With`) | **always the shell**: `template_engine.default.main` (the landing). The controller is NOT run | controller runs |
| `fetch` from `engeen.js` | middlewares + controller → Commands (JSON) | controller runs |
| Error | dialog (Commands) / HTML curtain | JSON `{error, code, request_id}` / text |

Consequence: **a browser navigation to `/login` or `/start` never reaches their controllers.** The landing doubles as a public *shell*: when `location.pathname !== '/'` it requests the real view with `fetch`, so the route middlewares run on it (a 401 sends the user to `/login`). Never rely on `header('Location')` in a controller: middlewares must short-circuit.

`header('Content-Type: …')` is not set globally: Exhaust sets the type of every response. Errors thrown in `App::run()` do not reach `set_exception_handler` (that one only covers bootstrap errors); report them with `ErrorResponder::reportUsing(...)` (example in `bootstrap.php`).

---

## Routing and middlewares

`config/routes.php`, with the aliases `get/post/put/patch/delete`:

```php
$routes->get('/start', [Wellcome::class, 'showStartPage'])->name('start')->middleware('auth');
$routes->post('/login', [Authenticate::class, 'verifyCredentials'])->middleware(['throttle:5,60']);
```

- **Route middlewares** implement `Exhaust\Contracts\RouteMiddlewareBlueprint` (`handle(Request, Closure $next)`) and *cut*: return a `Response` or throw an `HttpException`; the controller never runs. `App\Middlewares\RequireAuth` (alias `auth`, registered in `bootstrap.php`) redirects navigations with `Response::redirect('/login')` and throws `UnauthorizedHttpException` (401) for async and api requests. Register aliases in `bootstrap.php`, not in `routes.php` (`route:cache` skips `routes.php`).
- Built-in aliases: `throttle:max,seconds`, `token`, `hmac`, `ip`, `idempotent`.
- The old `->middlewares([...])` + `Controller::__construct` flow was removed.
- An example `api` group (JSON, `throttle`, `auth`) is commented in `routes.php`.
- `readOnlySession()` releases the session lock for read-only routes; **never use it on login, logout or password changes**, and writes there need `sessionManager->write()`.

Console checks: `php bin/engeen route:check` (CI), `route:list`, `route:cache` on deploy.

`/health` (liveness) and `/ready` (DB check) are built in.

---

## Authentication

> **The login shipped here is a demo.** It shows how the pieces fit (route, `throttle`, session creation, dialogs, logout), not a login policy. Credential rules (user store, password policy, MFA, lockout, SSO...) differ in every real app: **implementers are expected to write their own login logic** — typically `App\Models\User::checkCredentials()` and/or `Authenticate::verifyCredentials()`. Keep the contract the rest of the skeleton relies on (below) when you replace it.

- `POST /login` (`Authenticate::verifyCredentials`): reads `userEmail`/`userPassword` from **`rawBody()`** (Exhaust casts the payload: `"123456"` becomes int, `"TRUE"` bool, `"1.50"` float, which would alter a password), requires string values, answers the same dialog for every failure, verifies a dummy hash for unknown emails, and catches `SessionAdminException`/`SessionReopenException` from `createUserSession()` (it calls `terminate()` and answers a dialog, not a 500).
- `POST /logout` calls `sessionManager->terminate()`. It is POST (a GET can be forged cross-site); `GET /logout` answers 405.
- **Contract to keep when replacing the demo:** success means calling `app()->sessionManager->createUserSession($userId)` (catching `SessionAdminException`/`SessionReopenException`), failure answers one generic message, secrets are read unaltered (`RawInput`), and `POST /login` stays throttled.
- `App\Support\AuthSession::isAuthenticated()` / `userId()` are the only readers of the session keys (`$_SESSION['sessionadmin']['isUser'|'id_user']`).
- **Brute force:** `throttle:5,60` on `POST /login` (`LOGIN_THROTTLE_ATTEMPTS`), per client IP, counters in `storage/cache`. Behind a reverse proxy `REMOTE_ADDR` is the proxy: every user shares one bucket. Restore the real IP in the web server (`mod_remoteip`, nginx `realip`), do not trust `X-Forwarded-For` in the app. Several app servers need a shared cache store.
- **Session cookie:** one cookie, `HttpOnly`, `SameSite=Lax`, and `Secure` when `$_SERVER['HTTPS']` is set. Behind TLS termination make the web server set `HTTPS=on`. Do not call `setcookie()` for it.
- Run `php -S` only for development.

---

## Errors

`NotFound` answers async requests to unknown paths with status **404** and a dialog. Browsers get the shell for unknown GETs (SPA deep links), `404.html` for other methods, `405` + `Allow` for a known path with another method. Curtains live in `resources/html_curtains/` (`{status}.html`, `4xx.html`, `500.html`; `maintainance.html` and `construction.html` for 503). `exception.show_detail` and `debug.*` are off by default: turn them on only in development.

---

## Configuration

`config/config.php` reads secrets with `env()` (see `.env.example`). New keys: `routing`, `maintenance`, `headless`, `health`, `session.default_mode`, `request.legacy_null_as_empty_string`, `exception.dialog`.

---

## Console and migrations

```bash
php bin/engeen list
php bin/engeen migrate            # additive: only runs what has not run
php bin/engeen make:migration create_orders_table
php bin/engeen tenancy:audit --path=App/Models
```

`make:controller|model|job|command|middleware` are **disabled** in `config/console.php`: they write to `app/` and this skeleton uses `App/` (pending in Exhaust).

`bin/seed.php` is legacy (the destructive `bin/migrate.php` was removed). It refuses `APP_ENV=production` (or unset), name the database, and need you to type its name in a terminal.

---

## Frontend assets

`public/assets/js/engeen.js` and `drivers/` are committed; `tests/AssetsTest.php` fails when they differ from `vendor/seba1rx/exhaust/resources/js`. After `composer update` run `php bin/publish-assets.php` (it never aborts if a dependency is missing). jQuery, the admin theme, SweetAlert2 and Icomoon are third-party and not published.

`engeen.js` notes: `Engeen.executeCommands()` is async; `Engeen.request.onError(status, data)` is overridable; `Commands::script()` accumulates; `includeScript`/`includeCss` work. Do not fire parallel requests while logging in (an in-flight request with the old session id can overwrite the new cookie; exhaust 1.2.1 known issue).

---

## Tests

```bash
composer test        # phpunit --display-warnings
```

The HTTP tests start `php -S` and use curl, with a MySQL database named **`engeen_test`** that they create tables in and DROP (`TEST_DB_HOST/USERNAME/PASSWORD`, default `127.0.0.1`, `root`, `password`). They refuse any other database name. `CleanInstallTest` runs `composer create-project` from a local copy (needs network; `SKIP_CLEAN_INSTALL=1` skips it). Xdebug loaded twice prints "Cannot load Xdebug": it is an environment problem.

---

## Docker

See `docker/README.md`.

## AI-assisted development

[`llms.txt`](llms.txt) is the guide for coding agents. The engine's is [`vendor/seba1rx/exhaust/llms.txt`](vendor/seba1rx/exhaust/llms.txt). Upgrading an existing app: [UPGRADE.md](UPGRADE.md).
