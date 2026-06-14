<?php

declare(strict_types=1);

namespace App\Middlewares;

final class XHRAuthentication
{

    public function __invoke(): void
    {
        if (!isset($_SESSION['isUser']) || !$_SESSION['isUser']) {
            app()->terminate_session = true;
        }
    }
}
