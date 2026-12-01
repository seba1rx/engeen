<?php

declare(strict_types=1);

namespace App\Support;

use Exhaust\Request\Request;

/**
 * Reads body fields exactly as the client sent them.
 *
 * Exhaust casts the payload by type ("123456" becomes int, "TRUE" bool,
 * "1.50" float), which is wrong for secrets: a password must be compared
 * byte for byte. rawBody() keeps the original bytes.
 */
final class RawInput
{
    /**
     * @return string|null the field when it exists and is a string, else null
     */
    public static function string(Request $request, string $key): ?string
    {
        $value = self::fields($request)[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(Request $request): array
    {
        $raw = $request->rawBody();

        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }

        parse_str($raw, $form);

        return $form;
    }
}
