<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Models\User;
use Exhaust\Contracts\RouteMiddlewareBlueprint;
use Exhaust\Http\Middleware\RequireCredentialVersion;
use Exhaust\Request\Request;

/**
 * Ends the sessions opened before the user's last password change.
 *
 * Wraps Exhaust's RequireCredentialVersion with this app's lookup, so the route
 * spec stays a plain string (alias `credentials`, registered in bootstrap.php)
 * and `route:cache` can cache it (closures can not be cached).
 */
final class RequireCurrentCredentials implements RouteMiddlewareBlueprint
{
    public function handle(Request $request, \Closure $next): mixed
    {
        $middleware = new RequireCredentialVersion(
            static fn (int|string $id): ?int => User::currentCredentialVersion((int) $id)
        );

        return $middleware->handle($request, $next);
    }
}
