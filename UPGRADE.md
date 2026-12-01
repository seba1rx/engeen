# Upgrading an app created from Engeen 1.0.x to 1.1.0

`composer update` only updates `vendor/`. **Your copies of controllers, middlewares, routes and config are not touched**, and the 1.0.x ones are insecure (the demo login accepts any password, logout does not end the session, guards do not cut). Fix them by hand, in this order. The reference for each file is this repository.

## 1. Security (do this first, before any deploy)

- [ ] `composer require seba1rx/exhaust:^1.2.1 seba1rx/sessionadmin:^3.0.3`.
- [ ] **Empty the session store** (e.g. delete the files in `session.save_path`) when you deploy sessionadmin >= 3.0.2: sessions that are already authenticated are not invalidated by the upgrade. Everyone logs in again; some browsers keep an old cookie without `domain` for up to `sessionLifetime`.
- [ ] `App/Controllers/Authentication/Authenticate.php`: require a user (`is_ok` AND `data !== false`), read `userEmail`/`userPassword` from `rawBody()` as strings (`App\Support\RawInput`), one message for every failure, catch `SessionAdminException` and `SessionReopenException` around `createUserSession()`. The 1.0 demo answered "Logged in!" for wrong credentials; real apps must not inherit that. Your own credential logic can live in `User::checkCredentials()`: `Authenticate` only needs `data !== false` for success. The shipped login is a demo: replace it with your own.
- [ ] `App/Models/User.php::checkCredentials()`: verify a dummy hash when the email does not exist.
- [ ] `App/Controllers/Wellcome.php::logout()`: call `app()->sessionManager->terminate()` (it only set a flag) and register it as `POST /logout` (change the templates that did `Engeen.request.get({url:'/logout'})` to `post`).
- [ ] Replace `App/Middlewares/Authentication.php` and `XHRAuthentication.php` with `RequireAuth.php`; add `\Exhaust\Http\Pipeline::alias('auth', \App\Middlewares\RequireAuth::class);` to `bootstrap.php`; in `config/routes.php` replace `->middlewares(['Authentication'])` with `->middleware('auth')`. Simplify `App/Controllers/Controller.php` (no middleware loop).
- [ ] Add `App/Support/AuthSession.php` and use it everywhere instead of `$_SESSION['isUser']` / `$_SESSION['user_id']` (the library writes `$_SESSION['sessionadmin']['isUser'|'id_user']`: the 1.0 guards read keys that never existed).
- [ ] `config/routes.php`: `throttle` on `POST /login`; if the app is behind a proxy restore the real IP in the web server (see README).
- [ ] `config/config.php`: `exception.show_detail => false`, `debug.frontend/database => false`, DB credentials via `env()`.

## 2. Bootstrap and config

- [ ] `.env` (from `.env.example`, gitignored) and `Exhaust\Config\Env::load(APP_ROOT, required: [...])` in `bootstrap.php`.
- [ ] Before `activateSession()`: `ini_set('session.use_strict_mode','1')`, `ini_set('session.cookie_samesite','Lax')`. No `setcookie()` for the session.
- [ ] `public/index.php`: `define('APP_ROOT', dirname(__DIR__))`; remove `header('Content-Type: application/json')`.
- [ ] Copy `config/constants.php` and `config/templating/*.php` (they use `Exhaust\Support\Paths`; `rtrim($x, "public")` trims characters, not a suffix).
- [ ] New config keys: `routing`, `maintenance`, `headless`, `health`, `session.default_mode`, `request.legacy_null_as_empty_string`, `exception.dialog`.
- [ ] `NotFound` now answers 404: add a dialog. Add `resources/html_curtains/` (`404`, `4xx`, `500`, `maintainance`, `construction`). Errors of `App::run()` no longer reach `set_exception_handler`: use `ErrorResponder::reportUsing()`.
- [ ] Clear `storage/templates_compile/*` (Twig does not recompile changed templates when `debug` is off).

## 3. Frontend

- [ ] `php bin/publish-assets.php` (the 1.0 `engeen.js` has no `onError`, and `includeScript`/`includeCss` did not work). `executeCommands()` is async.
- [ ] A browser GET to a spa route always renders the main template and never reaches the controller. Copy the shell script of `resources/engeen_templates/landing/landing.html.twig`, and use `Engeen.route('/start')` (not `window.location.href` to a view that needs the controller) after login.
- [ ] jQuery clients: 4xx/5xx now run `.fail()`.
- [ ] Do not fire parallel requests while logging in.

## 4. Console, migrations, tests

- [ ] Copy `bin/engeen` and `config/console.php`; if your app uses `App/` (capital) disable `make:controller|model|job|command|middleware` (pending in exhaust). `route:check` in CI, `route:cache` on deploy.
- [ ] Migrations: move `Database/Migration.php::up()` to `database/migrations/*.php`, run `php bin/engeen migrate`, and delete `bin/migrate.php` and `Database/Migration.php` (they dropped every table on each run).
- [ ] Docker: `Dockerfile` and `docker/`; `chown www-data storage`, never `chmod 777`.
- [ ] Tests: copy `tests/Support` and `tests/Security`; use a database named `engeen_test` (they DROP its tables).
