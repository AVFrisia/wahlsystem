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
     * Hashed client address. Never store the plain IP.
     */
    public static function voterHash(): string
    {
        return sha1($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
