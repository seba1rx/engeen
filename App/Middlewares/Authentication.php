<?php

declare(strict_types=1);

namespace App\Middlewares;

final class Authentication
{

    public function __invoke(): void
    {
        if (!isset($_SESSION['isUser']) || !$_SESSION['isUser']) {
            header("Location: /login");
        }
    }
}
