<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\InvalidInputException;

/**
 * Per-session CSRF token, rendered into every form and verified on POST.
 */
final class Csrf
{
    private const SESSION_KEY = 'csrf_token';

    public static function token(): string
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !\is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * @throws InvalidInputException
     */
    public static function assertValid(mixed $submitted): void
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? null;

        if (!\is_string($submitted) || !\is_string($expected) || !hash_equals($expected, $submitted)) {
            throw new InvalidInputException('Ungültiges Formular-Token. Bitte die Seite neu laden.');
        }
    }
}
