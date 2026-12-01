<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Single place that reads the authentication state of the current session.
 *
 * seba1rx/sessionadmin writes it under $_SESSION['sessionadmin'] (`isUser`,
 * `id_user`). Guards, controllers and views must go through this class and
 * never read those keys (or any `$_SESSION['isUser']`-style key) directly.
 */
final class AuthSession
{
    public static function isAuthenticated(): bool
    {
        return ($_SESSION['sessionadmin']['isUser'] ?? false) === true
            && self::userId() !== null;
    }

    /**
     * @return int|null id of the logged-in user, null for guests
     */
    public static function userId(): ?int
    {
        $id = $_SESSION['sessionadmin']['id_user'] ?? null;

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null;
    }
}
