<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Whether the app has a database configured (DB_DATABASE set).
 *
 * The skeleton boots without one: the landing, the documentation, the login form
 * and /health work out of the box. Only what reads or writes data (the demo login,
 * the authenticated area) needs DB_* in .env and `php bin/engeen migrate`.
 */
final class Database
{
    public static function isConfigured(): bool
    {
        $name = env('DB_DATABASE');

        return is_string($name) && trim($name) !== '';
    }
}
