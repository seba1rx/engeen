# Upgrading an app created from Engeen

`composer update` only updates `vendor/`. **Your copies of controllers, middlewares, routes, templates and config are not touched**: apply these changes by hand. The reference for each file is this repository.

## 1.6.0 → 1.6.1 (tabmanager 1.4)

- [ ] `bootstrap.php`: add `defined('TABMANAGER_ENDPOINTS') || define('TABMANAGER_ENDPOINTS', false);` **before** `require_once APP_ROOT . '/vendor/autoload.php';` (copy the comment too). Without it, tabmanager answers `/tabmanager/*` with its own native session. Apply it even if `composer update` already gave you tabmanager 1.4: the line is what switches them off.
- [ ] If you installed tabmanager: `composer require seba1rx/tabmanager:^1.4` (add `--dev` if you keep it in `require-dev`), then `php bin/publish-assets.php`.

## 1.5.2 → 1.6.0 (exhaust 1.10, optional real time)

- [ ] `composer require seba1rx/exhaust:^1.10 -W`, then `php bin/publish-assets.php`. Read `vendor/seba1rx/exhaust/UPGRADE.md`, sections "1.9.0 → 1.9.1" and "1.9.1 → 1.10.0".
- [ ] Copy `App/Support/Realtime.php`, `App/Support/RealtimeNotReady.php`, `App/Controllers/RealtimeController.php`, `App/Controllers/TabsController.php`, `public/assets/app/realtime.js`, `public/assets/app/tabs.js` and `resources/engeen_templates/docs/realtime.html.twig` (only if you kept the documentation page).
- [ ] `config/config.php`: add `$websocketEnabled = (bool) env("WEBSOCKET_ENABLED", false);` at the top, replace the `websocket` block with the new one, add the `tabmanager` block, and append `centrifugo` to `request.api_prefixes` when `$websocketEnabled` (copy those parts).
- [ ] `bootstrap.php`: the `Realtime::boot()` block before `date_default_timezone_set(...)`, and the `Realtime::tabHandler()` block before `activateSession()` (copy both).
- [ ] `config/routes.php`: `App\Support\Realtime::CREDENTIALS` instead of `'credentials:App\Models\User::currentCredentialVersion'` in the authenticated group (and in your own protected routes), and `App\Support\Realtime::routes($routes);` before `return`. Run `route:cache` again if you cache routes.
- [ ] `config/console.php`: `...App\Support\Realtime::commands(),` in `commands` and `App\Support\Realtime::schedule($schedule);` in `schedule`.
- [ ] `config/templating/twig.php`: the `realtime` function. Templates: the `realtime().tabmanager` block at the end of `partials/head.html.twig`, and the `realtime().websocket` blocks of `main/starter.html.twig` plus `window.EngeenRealtime?.stop();` in its Logout link.
- [ ] Login (`Authenticate`): `Realtime::rememberCredentialVersion(...)` instead of `CredentialVersion::remember(...)`, then `Realtime::beginSession()`, and catch `\Throwable` around them. Logout (`Wellcome::logout()`): `Realtime::endSession()` in its own try/catch before `terminate()`. Your own password change: `Realtime::rememberCredentialVersion($new)`.
- [ ] To turn the real time on: `composer require seba1rx/exhaust-websocket seba1rx/tabmanager`, `php bin/publish-assets.php`, the `WEBSOCKET_*` / `TABMANAGER_*` keys of `.env.example`, then `php bin/engeen websocket:table`, `migrate` and `websocket:config` (documentation page, "Real time").

## 1.5.1 → 1.5.2

- [ ] In `App/Models/Person.php` remove `protected $dateFormat = 'U';`. Keep it only if your own `people.created_at` and `updated_at` columns are integers; in that case `birth_date` needs another solution, because that setting also applies to it.

## 1.5.0 → 1.5.1 (exhaust 1.9)

- [ ] `composer require seba1rx/exhaust:^1.9.0 -W`. Read `vendor/seba1rx/exhaust/UPGRADE.md`, section "1.8.0 → 1.9.0".
- [ ] Queued jobs that call `beginTransaction()` must commit or roll back before returning. `DB::transaction()` needs no change.

## 1.4.0 → 1.5.0 (exhaust 1.8)

- [ ] `composer require seba1rx/exhaust:^1.8.0 seba1rx/sessionadmin:^3.1.0 -W`, then `php bin/publish-assets.php`. **Publish the assets:** the `assignValue` security fix is in `engeen.js`. Read `vendor/seba1rx/exhaust/UPGRADE.md`, sections "1.5.1 → 1.5.2", "1.5.2 → 1.6.0", "1.6.1 → 1.7.0" and "1.7.0 → 1.8.0".
- [ ] Search your code for `Commands::assignValue(`: names must be plain identifiers or dotted paths (`config.theme`).
- [ ] With tenancy: a parent of a `ScopedViaParent` model that has a text key must declare `protected $keyType = 'string';`.
- [ ] Optional: add `"text_fields" => []` to `"request"` in `config/config.php` and list there the fields that must stay text (codes, document numbers).

## 1.3 → 1.4 (exhaust 1.5)

- [ ] `composer require seba1rx/exhaust:^1.5.1 -W`, then `php bin/publish-assets.php`. Read `vendor/seba1rx/exhaust/UPGRADE.md`, sections "1.4.1 → 1.5.0" and "1.5.0 → 1.5.1".
- [ ] `throttle` now limits routes declared without `->name()`: review those limits, and `php bin/engeen route:cache` again if you cache routes.
- [ ] Run `php bin/engeen route:check`: it now fails on middlewares that can not be built.
- [ ] For `API_PREFIXES`: in `bootstrap.php` call `activateSession()` only `if (\Exhaust\App::usesSession($app->request))` and add `"api_prefixes"` to `"request"` in `config/config.php` (copy both).
- [ ] For `DB_TIMEZONE`: add `"timezone"` to `$dbconf` in `config/config.php` and pass it in `config/eloquent.php`. `TIMESTAMP` values are then read in that zone: leave it unset if your data assumes the server's.

## 1.3.0 → 1.3.1 (exhaust 1.4.1)

- [ ] `composer require seba1rx/exhaust:^1.4.1 -W` (PHPMailer 7.4.1 replaces the 6.x with open security advisories). Read `vendor/seba1rx/exhaust/UPGRADE.md`, section "1.4.0 → 1.4.1".

## 1.2 → 1.3 (exhaust 1.4)

- [ ] `composer require seba1rx/exhaust:^1.4.0 seba1rx/sessionadmin:^3.0.5`, then `php bin/publish-assets.php` (new `engeen.js` and SweetAlert2 driver: toasts stay on screen, the `echo` command, timer dialogs). Read `vendor/seba1rx/exhaust/UPGRADE.md`, sections "1.3.1 → 1.3.2" (`ZipTool` and `TextFileTool` write under `storage/`), "1.3.2 → 1.3.3" (`MinifyTool` keeps line breaks, `CastingTool` follows the payload rules, `/ready` hides exception text) and "1.3.3 → 1.4.0" (the timer callback of a dialog also runs when it is closed early).
- [ ] `credentials` is built into exhaust 1.4.0: in `config/routes.php` write `'credentials:App\Models\User::currentCredentialVersion'` instead of `'credentials'`, remove `Pipeline::alias('credentials', ...)` from `bootstrap.php` and delete `App/Middlewares/RequireCurrentCredentials.php`. `User::currentCredentialVersion()` takes `int|string` (the session id).
- [ ] `public/assets/app/shell.js`: copy it (`engeen.js` renders `echo` now; the shell's own `renderDocument` is gone).
- [ ] Session cookie: in `bootstrap.php` remove `ini_set("session.cookie_samesite", "Lax");` and pass `'secure' => $app->conf->session->secure ?? null, 'sameSite' => $app->conf->session->sameSite ?? 'Lax', 'trustedProxies' => ...` to `new ExhaustSessionAdmin([...])` (copy the block). Add `'secure' => null, 'sameSite' => 'Lax',` to `"session"` in `config/config.php`. Behind a TLS proxy, list it in `TRUSTED_PROXIES`.
- [ ] Replace `Commands::script("setTimeout(() => Engeen.popToast...))")` with `Commands::toast('success', ['title' => ...])`. A dialog opened with `Swal.fire()` inside `Commands::script()` is closed at once: use `Commands::dialog()` (with `timer` for a timed one), as `Authenticate` does now for "Logged in!" (copy it: no `setTimeout` fallback, the timer callback runs however the dialog closes).
- [ ] Copy `App/Support/UnauthorizedLeadsToLogin.php` and register it in `bootstrap.php` (`$app->onResponse(new \App\Support\UnauthorizedLeadsToLogin());`), the `timer` of the logout dialog in `Wellcome::logout()` and the redirect at the top of `Wellcome::showLogin()`.
- [ ] `UserController::edit`: copy the 404 for an id that is not a positive integer or a user that does not exist. `login.html.twig`: copy `attemptLogin()` (one login at a time).
- [ ] Maintenance mode works with Twig now (`app()->enMantencion()` in `public/index.php`); `maintainance.html`/`construction.html` are run as PHP files.
- [ ] `config/config.php`: `"request" => ["csrf" => true, ...]`. Every page that sends a non-GET request must print `{{ csrf_meta() }}` in its `<head>` (the shell, `login.html.twig` and `starter.html.twig` already do); scripts and clients that POST to `spa` routes without `engeen.js` must send the `X-CSRF-Token` header, or get 419. Guest data in `$_SESSION` (a cart) now survives between requests.
- [ ] **Security:** no view may receive `app()` or `app()->request` (`App::$conf` is public and holds the DB and mail passwords). Remove `"app" => app()` from `UserController::edit` and `"app" => app()->request` from `Wellcome::showStartPage`, and the `{{ app|json_encode }}` dumps from `user/show.html.twig` and `main/starter.html.twig`.
- [ ] Copy `public/assets/libraries/` (Bootstrap 5.0.2, SweetAlert2 11.26.26), `public/assets/app/` (`shell.js`, `app.css`) and `resources/engeen_templates/partials/`. Replace the shell script of `landing.html.twig` with `EngeenShell.boot();` and include `partials/head.html.twig` in every full-page view (or keep your own theme, loaded with absolute paths).
- [ ] `bootstrap.php`: `Env::load(APP_ROOT)` without `required`, and `config/eloquent.php` only `if (\App\Support\Database::isConfigured())`. Copy `App/Support/Database.php` and the "Database not configured" branch of `Authenticate`.
- [ ] `config/templating/twig.php`: add `'auto_reload' => !\Exhaust\Config\Env::isProduction(),` to the `\Twig\Environment` options, so edited views are recompiled outside production. In production, empty `storage/templates_compile/` on every deploy.

## 1.1 → 1.2 (exhaust 1.3)

Read `vendor/seba1rx/exhaust/UPGRADE.md`, section "1.2 → 1.3", first: tenancy writes that used to run now throw, the `error_log` line names the short class, JSON list bodies are no longer merged into the payload.

- [ ] `composer require seba1rx/exhaust:^1.3`, then `php bin/publish-assets.php` (engeen.js sends `X-CSRF-Token`).
- [ ] `php bin/engeen migrate`: adds `users.credential_version`. If you replaced the demo login, add an equivalent column to your user table.
- [ ] `App/Controllers/Authentication/Authenticate.php` (or your own login): `Request::rawString()` instead of `RawInput` (deleted); `LoginThrottle` counted before the password check (429 with `retryAfter()`); `CredentialVersion::remember()` after `createUserSession()`; `$attempt->succeeded()` at the end. Remove `throttle:5,60` from `POST /login`.
- [ ] `App/Models/User.php`: `Password::verify()`/`hash()`/`needsRehash()` instead of `password_verify`/`password_hash`; select `credential_version`; `currentCredentialVersion()` and `changePassword()`. Same in `bin/seed.php`. Passwords over 72 bytes now fail: validate the length in forms with `Password::tooLong()`.
- [ ] Add `App/Middlewares/RequireCurrentCredentials.php` and its alias in `bootstrap.php`: `Pipeline::alias('credentials', ...)`. (Going on to the next version? Skip it: with exhaust 1.4.0 `credentials` is built in, see the section above.)
- [ ] `config/routes.php`: authenticated routes in `->group(['middleware' => ['auth', 'credentials', 'csrf'], 'no_store' => true], ...)`; `->middleware('csrf')` on `POST /logout`.
- [ ] CSRF: add the `csrf_meta()` function to `config/templating/twig.php` and `{{ csrf_meta() }}` to the `<head>` of the shell (`landing.html.twig`), `login.html.twig` and `starter.html.twig`. Keep `request.csrf => false` (see CHANGELOG, Known issues).
- [ ] `config/config.php`: `request.csrf`, `request.trusted_proxies` (`TRUSTED_PROXIES` in `.env`). Behind a load balancer, list it, or every user shares its IP in the throttles.
- [ ] `config/eloquent.php`: `setEventDispatcher(...)`. **Review your model events and observers first**: they never ran before and will now.
- [ ] `bootstrap.php`: `ErrorResponder::convertPhpErrors()`, `withContext(...)`, reporters with `addReporter()` (not `reportUsing()`); `app()->onResponse(...)` for security headers. `public/index.php`: an exception handler only around the bootstrap (`restore_exception_handler()` before `run()`). With `convertPhpErrors()` warnings become 500s: run your test suite.
- [ ] `config/console.php`: remove the `disable` list of `make:*` (exhaust 1.3 writes into `App/`). Files that 1.2 generated in `app/` must move to `App/`.
- [ ] Routes with personal data outside the group: `->noStore()`.

## 1.0 → 1.1

### 1. Security (do this first, before any deploy)

- [ ] `composer require seba1rx/exhaust:^1.2.1 seba1rx/sessionadmin:^3.0.3`.
- [ ] **Empty the session store** (e.g. delete the files in `session.save_path`) when you deploy sessionadmin >= 3.0.2: sessions that are already authenticated are not invalidated by the upgrade. Everyone logs in again; some browsers keep an old cookie without `domain` for up to `sessionLifetime`.
- [ ] `App/Controllers/Authentication/Authenticate.php`: require a user (`is_ok` AND `data !== false`), read `userEmail`/`userPassword` from `rawBody()` as strings (`App\Support\RawInput`), one message for every failure, catch `SessionAdminException` and `SessionReopenException` around `createUserSession()`. The 1.0 demo answered "Logged in!" for wrong credentials; real apps must not inherit that. Your own credential logic can live in `User::checkCredentials()`: `Authenticate` only needs `data !== false` for success. The shipped login is a demo: replace it with your own.
- [ ] `App/Models/User.php::checkCredentials()`: verify a dummy hash when the email does not exist.
- [ ] `App/Controllers/Wellcome.php::logout()`: call `app()->sessionManager->terminate()` (it only set a flag) and register it as `POST /logout` (change the templates that did `Engeen.request.get({url:'/logout'})` to `post`).
- [ ] Replace `App/Middlewares/Authentication.php` and `XHRAuthentication.php` with `RequireAuth.php`; add `\Exhaust\Http\Pipeline::alias('auth', \App\Middlewares\RequireAuth::class);` to `bootstrap.php`; in `config/routes.php` replace `->middlewares(['Authentication'])` with `->middleware('auth')`. Simplify `App/Controllers/Controller.php` (no middleware loop).
- [ ] Add `App/Support/AuthSession.php` and use it everywhere instead of `$_SESSION['isUser']` / `$_SESSION['user_id']` (the library writes `$_SESSION['sessionadmin']['isUser'|'id_user']`: the 1.0 guards read keys that never existed).
- [ ] `config/routes.php`: `throttle` on `POST /login`; if the app is behind a proxy restore the real IP in the web server (see README).
- [ ] `config/config.php`: `exception.show_detail => false`, `debug.frontend/database => false`, DB credentials via `env()`.

### 2. Bootstrap and config

- [ ] `.env` (from `.env.example`, gitignored) and `Exhaust\Config\Env::load(APP_ROOT, required: [...])` in `bootstrap.php`.
- [ ] Before `activateSession()`: `ini_set('session.use_strict_mode','1')`, `ini_set('session.cookie_samesite','Lax')`. No `setcookie()` for the session.
- [ ] `public/index.php`: `define('APP_ROOT', dirname(__DIR__))`; remove `header('Content-Type: application/json')`.
- [ ] Copy `config/constants.php` and `config/templating/*.php` (they use `Exhaust\Support\Paths`; `rtrim($x, "public")` trims characters, not a suffix).
- [ ] New config keys: `routing`, `maintenance`, `headless`, `health`, `session.default_mode`, `request.legacy_null_as_empty_string`, `exception.dialog`.
- [ ] `NotFound` now answers 404: add a dialog. Add `resources/html_curtains/` (`404`, `4xx`, `500`, `maintainance`, `construction`). Errors of `App::run()` no longer reach `set_exception_handler`: use `ErrorResponder::reportUsing()`.
- [ ] Clear `storage/templates_compile/*` (Twig does not recompile changed templates when `debug` is off).

### 3. Frontend

- [ ] `php bin/publish-assets.php` (the 1.0 `engeen.js` has no `onError`, and `includeScript`/`includeCss` did not work). `executeCommands()` is async.
- [ ] A browser GET to a spa route always renders the main template and never reaches the controller. Copy the shell script of `resources/engeen_templates/landing/landing.html.twig`, and use `Engeen.route('/start')` (not `window.location.href` to a view that needs the controller) after login.
- [ ] jQuery clients: 4xx/5xx now run `.fail()`.
- [ ] Do not fire parallel requests while logging in.

### 4. Console, migrations, tests

- [ ] Copy `bin/engeen` and `config/console.php`; if your app uses `App/` (capital) disable `make:controller|model|job|command|middleware` (pending in exhaust). `route:check` in CI, `route:cache` on deploy.
- [ ] Migrations: move `Database/Migration.php::up()` to `database/migrations/*.php`, run `php bin/engeen migrate`, and delete `bin/migrate.php` and `Database/Migration.php` (they dropped every table on each run).
- [ ] Docker: `Dockerfile` and `docker/`; `chown www-data storage`, never `chmod 777`.
- [ ] Tests: copy `tests/Support` and `tests/Security`; use a database named `engeen_test` (they DROP its tables).
