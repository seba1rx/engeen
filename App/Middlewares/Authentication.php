<?php

declare(strict_types=1);

namespace App\Middlewares;

/**
 * Session guard for full-page (Navigation) routes only.
 *
 * Sends a redirect header and lets the controller action run regardless —
 * headers alone don't stop PHP execution. The redirect only has effect
 * because the browser follows it and never renders the response body it
 * ignores. Do NOT use this on XHR/Fetch routes: async clients don't follow
 * `Location` redirects, so they would receive whatever the action produces
 * instead of being blocked. Use XHRAuthentication for those.
 */
final class Authentication
{

    public function __invoke(): void
    {
        if (!isset($_SESSION['isUser']) || !$_SESSION['isUser']) {
            header("Location: /login");
        }
    }
}
