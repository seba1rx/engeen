# Upgrading an app created from Engeen

`composer update` only updates `vendor/`. **Your copies of controllers, middlewares, routes, templates and config are not touched**: apply these changes by hand. The reference for each file is this repository.

## 1.1 → 1.2 (exhaust 1.3)

Read `vendor/seba1rx/exhaust/UPGRADE.md`, section "1.2 → 1.3", first: tenancy writes that used to run now throw, the `error_log` line names the short class, JSON list bodies are no longer merged into the payload.

- [ ] `composer require seba1rx/exhaust:^1.3`, then `php bin/publish-assets.php` (engeen.js sends `X-CSRF-Token`).
- [ ] `php bin/engeen migrate`: adds `users.credential_version`. If you replaced the demo login, add an equivalent column to your user table.
- [ ] `App/Controllers/Authentication/Authenticate.php` (or your own login): `Request::rawString()` instead of `RawInput` (deleted); `LoginThrottle` counted before the password check (429 with `retryAfter()`); `CredentialVersion::remember()` after `createUserSession()`; `$attempt->succeeded()` at the end. Remove `throttle:5,60` from `POST /login`.
- [ ] `App/Models/User.php`: `Password::verify()`/`hash()`/`needsRehash()` instead of `password_verify`/`password_hash`; select `credential_version`; `currentCredentialVersion()` and `changePassword()`. Same in `bin/seed.php`. Passwords over 72 bytes now fail: validate the length in forms with `Password::tooLong()`.
- [ ] Add `App/Middlewares/RequireCurrentCredentials.php` and its alias in `bootstrap.php`: `Pipeline::alias('credentials', ...)`.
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
