<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Thin helpers around raw request data so controllers stay readable.
 */
final class Request
{
    public static function query(string $name): mixed
    {
        return $_GET[$name] ?? null;
    }

    public static function post(string $name): mixed
    {
        return $_POST[$name] ?? null;
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    /**
     * Raw client address. It is only ever passed to the service, which hashes
     * it before it can reach a vote file.
     */
    public static function clientAddress(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
}
