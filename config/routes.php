<?php

/**
 * Route definition. Use the short aliases get/post/put/patch/delete.
 *
 * Route parameters are wrapped in curly braces: "resource/{id}/action".
 * Access control is done with route middlewares, which short-circuit:
 *
 *   $routes->get('/start', [Controller::class, 'action'])->middleware('auth');
 *
 * `auth` is registered in bootstrap.php. `csrf` and `credentials` are built in: engeen.js
 * sends the token of the csrf-token meta tag on non-GET requests, and `credentials:Class::method`
 * names the static method that gives a user's current credential version.
 *
 * Recommended REST conventions:
 *
 * ACTION            | METHOD  | ROUTE
 * -------------------------------------------------
 * index             | GET     | /resource
 * create            | GET     | /resource/create
 * store             | POST    | /resource
 * show              | GET     | /resource/{id}
 * edit              | GET     | /resource/{id}/edit
 * update            | PUT     | /resource/{id}
 * destroy           | DELETE  | /resource/{id}
 */

use Exhaust\Routing\Route;

$routes = new Route();

$routes
    ->get('/', [App\Controllers\Wellcome::class, 'showLandingPage'])
    ->name('base');

$routes
    ->get('/documentation', [App\Controllers\Documentation::class, 'show'])
    ->name('doc');

// live demo of the documentation: the same data rendered by another template engine
$routes
    ->get('/documentation/engines/{engine}', [App\Controllers\Documentation::class, 'engineDemo'])
    ->name('doc.engine');

$routes
    ->get('/login', [App\Controllers\Wellcome::class, 'showLogin'])
    ->name('show_login');

// Brute force is limited inside Authenticate with Exhaust\Security\LoginThrottle
// (per email + IP, counted before the password check). Behind a proxy set
// request.trusted_proxies (TRUSTED_PROXIES) or every user shares the proxy's IP.
$routes
    ->post('/login', [App\Controllers\Authentication\Authenticate::class, 'verifyCredentials'])
    ->name('attempt_login');

// POST + CSRF token: a logout can not be triggered from another site. The global
// check (request.csrf in config.php) already covers every SPA POST, /login included;
// the csrf middleware here and on the group below keeps them protected even if
// someone turns the global check off.
$routes
    ->post('/logout', [App\Controllers\Wellcome::class, 'logout'])
    ->name('logout')
    ->middleware('csrf');

// Authenticated area: guests are cut (auth), sessions opened before a password
// change are ended (credentials; with websocket on, also those replaced by a later
// login on another browser, see App\Support\Realtime::credentialVersion), non-GET
// requests need the session's CSRF token (csrf: engeen.js sends it from the meta tag)
// and answers are never cached (no_store).
$routes->group(['middleware' => ['auth', App\Support\Realtime::CREDENTIALS, 'csrf'], 'no_store' => true], function (Route $r): void {
    $r->get('/start', [App\Controllers\Wellcome::class, 'showStartPage'])->name('start');
    $r->get('/profile', [App\Controllers\UserController::class, 'showUserProfile'])->name('profile');
    $r->get('/users/{id}/edit', [App\Controllers\UserController::class, 'edit'])->name('user.edit');
});

// Optional real time (config "websocket" / "tabmanager", off by default): adds
// /centrifugo/*, /websocket/ticket, /realtime/notify and /tabs/* only when on.
App\Support\Realtime::routes($routes);

/*
 * Example: a JSON API group (always reaches the controller, no X-Requested-With needed,
 * errors answer {error, code, request_id}). Uncomment and adapt:
 *
 * $routes->group([
 *     'prefix' => 'api/v1',
 *     'type' => 'api',
 *     'middleware' => ['throttle:60,60', 'auth', 'credentials:App\Models\User::currentCredentialVersion'],   // 401 JSON to guests
 *     'no_store' => true,
 *     'session' => 'readonly',                       // only for routes that never write $_SESSION
 * ], function (Route $r) {
 *     $r->get('/me', [App\Controllers\Api\MeController::class, 'show'])->name('api.me');
 * });
 *
 * This example is called by your own pages (session auth). For a public API without a session
 * set API_PREFIXES and authenticate with `token` or your own middleware instead of `auth`.
 *
 * readOnlySession(): never on login, logout or a password change (they must write the session).
 */

return $routes->all();
