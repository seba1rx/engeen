<?php

/**
 * Route definition. Use the short aliases get/post/put/patch/delete.
 *
 * Route parameters are wrapped in curly braces: "resource/{id}/action".
 * Access control is done with route middlewares, which short-circuit:
 *
 *   $routes->get('/start', [Controller::class, 'action'])->middleware('auth');
 *
 * `auth` and `credentials` are registered in bootstrap.php; `csrf` is built in
 * (engeen.js sends the token of the csrf-token meta tag on non-GET requests).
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
    ->get('/documentation', [\Exhaust\Controllers\Manager::class, 'showDocumentation'])
    ->name('doc');

$routes
    ->get('/login', [App\Controllers\Wellcome::class, 'showLogin'])
    ->name('show_login');

// Brute force is limited inside Authenticate with Exhaust\Security\LoginThrottle
// (per email + IP, counted before the password check). Behind a proxy set
// request.trusted_proxies (TRUSTED_PROXIES) or every user shares the proxy's IP.
$routes
    ->post('/login', [App\Controllers\Authentication\Authenticate::class, 'verifyCredentials'])
    ->name('attempt_login');

// POST + CSRF token: a logout can not be triggered from another site.
// POST /login carries no token (guest sessions can not keep one, see config.php
// request.csrf); it is still not reachable cross-site: an SPA route only reaches
// its controller with X-Requested-With, which needs a CORS preflight we never grant.
$routes
    ->post('/logout', [App\Controllers\Wellcome::class, 'logout'])
    ->name('logout')
    ->middleware('csrf');

// Authenticated area: guests are cut (auth), sessions opened before a password
// change are ended (credentials), non-GET requests need the session's CSRF token
// (csrf: engeen.js sends it from the meta tag) and answers are never cached (no_store).
$routes->group(['middleware' => ['auth', 'credentials', 'csrf'], 'no_store' => true], function (Route $r): void {
    $r->get('/start', [App\Controllers\Wellcome::class, 'showStartPage'])->name('start');
    $r->get('/profile', [App\Controllers\UserController::class, 'showUserProfile'])->name('profile');
    $r->get('/users/{id}/edit', [App\Controllers\UserController::class, 'edit'])->name('user.edit');
});

/*
 * Example: a JSON API group (always reaches the controller, no X-Requested-With needed,
 * errors answer {error, code, request_id}). Uncomment and adapt:
 *
 * $routes->group([
 *     'prefix' => 'api/v1',
 *     'type' => 'api',
 *     'middleware' => ['throttle:60,60', 'auth', 'credentials'],   // 401 JSON to guests
 *     'no_store' => true,
 *     'session' => 'readonly',                       // only for routes that never write $_SESSION
 * ], function (Route $r) {
 *     $r->get('/me', [App\Controllers\Api\MeController::class, 'show'])->name('api.me');
 * });
 *
 * readOnlySession(): never on login, logout or a password change (they must write the session).
 */

return $routes->all();
