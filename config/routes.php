<?php

/**
 * Route definition. Use the short aliases get/post/put/patch/delete.
 *
 * Route parameters are wrapped in curly braces: "resource/{id}/action".
 * Access control is done with route middlewares, which short-circuit:
 *
 *   $routes->get('/start', [Controller::class, 'action'])->middleware('auth');
 *
 * `auth` is registered in bootstrap.php (App\Middlewares\RequireAuth).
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

// Brute force: LOGIN_THROTTLE_ATTEMPTS (default 5) per minute per client IP;
// the counters are files in storage/cache (shared by all PHP workers of the host).
// Behind a reverse proxy / load balancer REMOTE_ADDR is the proxy's address, so
// every user would share ONE bucket: make the web server restore the real IP
// (Apache mod_remoteip, nginx realip_module with set_real_ip_from <proxy>)
// instead of trusting X-Forwarded-For here, which a client can forge to dodge it.
// With several app servers, give throttle a shared store (Redis/DB CacheBlueprint).
$routes
    ->post('/login', [App\Controllers\Authentication\Authenticate::class, 'verifyCredentials'])
    ->name('attempt_login')
    ->middleware(['throttle:' . (int) env('LOGIN_THROTTLE_ATTEMPTS', 5) . ',60']);

// POST, not GET: a GET logout can be triggered cross-site (CSRF).
$routes
    ->post('/logout', [App\Controllers\Wellcome::class, 'logout'])
    ->name('logout');

$routes
    ->get('/start', [App\Controllers\Wellcome::class, 'showStartPage'])
    ->name('start')
    ->middleware('auth');

$routes
    ->get('/profile', [App\Controllers\UserController::class, 'showUserProfile'])
    ->name('profile')
    ->middleware('auth');

$routes
    ->get('/users/{id}/edit', [App\Controllers\UserController::class, 'edit'])
    ->name('user.edit')
    ->middleware('auth');

/*
 * Example: a JSON API group (always reaches the controller, no X-Requested-With needed,
 * errors answer {error, code, request_id}). Uncomment and adapt:
 *
 * $routes->group([
 *     'prefix' => 'api/v1',
 *     'type' => 'api',
 *     'middleware' => ['throttle:60,60', 'auth'],   // auth answers 401 JSON to guests
 *     'session' => 'readonly',                       // only for routes that never write $_SESSION
 * ], function (Route $r) {
 *     $r->get('/me', [App\Controllers\Api\MeController::class, 'show'])->name('api.me');
 * });
 *
 * readOnlySession(): never on login, logout or a password change (they must write the session).
 */

return $routes->all();
