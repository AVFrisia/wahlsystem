<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private const VARIABLES = [
        'WAHL_STORAGE_DIR',
        'WAHL_TWIG_CACHE',
        'WAHL_APP_ENV',
        'WAHL_SECURE_COOKIES',
        'WAHL_RETENTION_DAYS',
        'WAHL_HASH_KEY',
    ];

    #[\Override]
    protected function setUp(): void
    {
        $this->clearEnvironment();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->clearEnvironment();
    }

    private function clearEnvironment(): void
    {
        foreach (self::VARIABLES as $variable) {
            putenv($variable);
        }
    }

    public function testProductionDefaults(): void
    {
        $config = Config::fromEnvironment('/projekt');

        self::assertSame(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wahlsystem', $config->storageDir);
        self::assertSame('/projekt/.cache/twig', $config->twigCacheDir);
        self::assertSame('/projekt/templates', $config->templateDir);
        self::assertFalse($config->debug);
        self::assertTrue($config->secureCookies);
        self::assertSame(7, $config->retentionDays);
        self::assertNull($config->hashKey);
    }

    public function testEnvironmentOverrides(): void
    {
        putenv('WAHL_STORAGE_DIR=/tmp/wahl-store/');
        putenv('WAHL_TWIG_CACHE=/tmp/wahl-cache');
        putenv('WAHL_APP_ENV=dev');
        putenv('WAHL_SECURE_COOKIES=0');
        putenv('WAHL_RETENTION_DAYS=14');
        putenv('WAHL_HASH_KEY=' . str_repeat('k', 32));

        $config = Config::fromEnvironment('/projekt');

        self::assertSame('/tmp/wahl-store', $config->storageDir);
        self::assertSame('/tmp/wahl-cache', $config->twigCacheDir);
        self::assertTrue($config->debug);
        self::assertFalse($config->secureCookies);
        self::assertSame(14, $config->retentionDays);
        self::assertSame(str_repeat('k', 32), $config->hashKey);
    }

    public function testRetentionDaysFallsBackToDefaultOnGarbage(): void
    {
        foreach (['0', '-3', 'garbage', ''] as $value) {
            putenv('WAHL_RETENTION_DAYS=' . $value);

            self::assertSame(7, Config::fromEnvironment('/projekt')->retentionDays, "WAHL_RETENTION_DAYS={$value}");
        }
    }

    public function testEmptyHashKeyMeansAutoGeneration(): void
    {
        putenv('WAHL_HASH_KEY=');

        self::assertNull(Config::fromEnvironment('/projekt')->hashKey);
    }
}
