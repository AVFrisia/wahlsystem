<?php

declare(strict_types=1);

namespace App;

/**
 * Runtime configuration, resolved from environment variables with sensible
 * production defaults.
 *
 * | Variable              | Default                        | Purpose                                  |
 * |-----------------------|--------------------------------|------------------------------------------|
 * | `WAHL_STORAGE_DIR`    | `<sys_temp>/wahlsystem`        | where `<pin>.json` files are written     |
 * | `WAHL_TWIG_CACHE`     | `<project>/.cache/twig`        | compiled Twig templates                  |
 * | `WAHL_APP_ENV`        | `prod`                         | `dev` enables Twig debug + strict vars   |
 * | `WAHL_SECURE_COOKIES` | `1`                            | set to `0` only when serving plain HTTP  |
 * | `WAHL_RETENTION_DAYS` | `7`                            | PINs stay reserved this long, then get recycled |
 * | `WAHL_HASH_KEY`       | generated in storage dir       | secret used to pseudonymise IP + session |
 */
final class Config
{
    public function __construct(
        public readonly string $storageDir,
        public readonly string $twigCacheDir,
        public readonly string $templateDir,
        public readonly bool $debug,
        public readonly bool $secureCookies,
        public readonly int $retentionDays,
        public readonly ?string $hashKey,
    ) {
    }

    /**
     * Environment variables are operator configuration, not request input:
     * whatever they contain is trusted everywhere downstream.
     *
     * @psalm-taint-escape input
     */
    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }

    public static function fromEnvironment(string $rootDir): self
    {
        $retention = (int) self::env('WAHL_RETENTION_DAYS', '7');
        $hashKey = self::env('WAHL_HASH_KEY', '');

        return new self(
            rtrim(self::env('WAHL_STORAGE_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wahlsystem'), '/'),
            rtrim(self::env('WAHL_TWIG_CACHE', $rootDir . '/.cache/twig'), '/'),
            $rootDir . '/templates',
            self::env('WAHL_APP_ENV', 'prod') === 'dev',
            self::env('WAHL_SECURE_COOKIES', '1') === '1',
            $retention > 0 ? $retention : 7,
            $hashKey === '' ? null : $hashKey,
        );
    }
}
