<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Support\AuthSession;
use Exhaust\Contracts\RouteMiddlewareBlueprint;
use Exhaust\Exceptions\UnauthorizedHttpException;
use Exhaust\Request\Request;
use Exhaust\Response\Response;

/**
 * Route guard: lets only authenticated users reach the controller.
 *
 * It short-circuits, the controller never runs for a guest:
 * - browser navigation (raw routes): a real redirect to /login;
 * - async (fetch) and api requests: 401, which engeen.js shows as a dialog.
 *
 * Registered as the `auth` alias in bootstrap.php:
 *   $routes->get('/start', [...])->middleware('auth');
 *
 * Note: a navigation GET to an `spa` route never reaches the middleware, it
 * renders the public shell (landing) which then requests the view by fetch.
 */
final class RequireAuth implements RouteMiddlewareBlueprint
{
    public function handle(Request $request, \Closure $next): mixed
    {
        if (AuthSession::isAuthenticated()) {
            return $next($request);
        }

        if ($request->isNavigation() && $request->routeType() !== 'api') {
            return Response::redirect('/login');
        }

        throw new UnauthorizedHttpException(null, 'Authentication required');
    }
}
