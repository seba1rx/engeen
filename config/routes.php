<?php

/**
 * Route definition:
 *
 * Use the Route class to add routes.
 *
 * $routes = new Route();
 * $routes
 *  ->registerGetRoute('/', [App\Controllers\Wellcome::class, 'showLandingPage'])
 *  ->name('base')
 *  ->middlewares(['Authentication']);
 *
 * Route parameters must be wrapped in curly braces: "resource/{id}/action"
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
    ->registerGetRoute('/', [App\Controllers\Wellcome::class, 'showLandingPage'])
    ->name('base');

$routes
    ->registerGetRoute('/documentation', [\Exhaust\Controllers\Manager::class, 'showDocumentation'])
    ->name('doc');

$routes
    ->registerGetRoute('/login', [App\Controllers\Wellcome::class, 'showLogin'])
    ->name('show_login');

$routes
    ->registerGetRoute('/logout', [App\Controllers\Wellcome::class, 'logout'])
    ->name('logout');

$routes
    ->registerGetRoute('/start', [App\Controllers\Wellcome::class, 'showStartPage'])
    ->name('start')
    ->middlewares(['Authentication']);

$routes
    ->registerGetRoute('/profile', [App\Controllers\UserController::class, 'showUserProfile'])
    ->name('profile')
    ->middlewares(['XHRAuthentication']);

$routes
    ->registerGetRoute('/users/{id}/edit', [App\Controllers\UserController::class, 'edit'])
    ->name('user.edit')
    ->middlewares(['Authentication']);

$routes
    ->registerPostRoute('/login', [App\Controllers\Authentication\Authenticate::class, 'verifyCredentials'])
    ->name('attempt_login');

return $routes->all();
