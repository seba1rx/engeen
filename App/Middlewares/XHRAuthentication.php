<?php

declare(strict_types=1);

namespace App\Middlewares;

/**
 * Session guard for async (XHR/Fetch) routes only.
 *
 * Sets app()->terminate_session, which Router::direct() checks right after
 * middlewares run — the controller action is skipped entirely and an empty
 * commands response is returned instead. This works because async requests
 * always get a JSON body, even an empty one ({}). Do NOT use this on
 * Navigation routes: App::sendHTTPResponse() requires an `echo` command and
 * throws a LogicException when none is queued. Use Authentication for those.
 */
final class XHRAuthentication
{

    public function __invoke(): void
    {
        if (!isset($_SESSION['isUser']) || !$_SESSION['isUser']) {
            app()->terminate_session = true;
        }
    }
}
