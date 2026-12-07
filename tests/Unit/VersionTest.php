<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Version;
use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase
{
    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wahlsystem-version-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    #[\Override]
    protected function tearDown(): void
    {
        @unlink($this->dir . '/' . 'version');
        @rmdir($this->dir);
    }

    public function testReadsStampFileWrittenAtDeployTime(): void
    {
        file_put_contents($this->dir . '/version', "06.12.2026 (a1b2c3d)\n");

        self::assertSame('06.12.2026 (a1b2c3d)', Version::resolve($this->dir));
    }

    public function testEmptyStampFileFallsThrough(): void
    {
        file_put_contents($this->dir . '/version', "\n");

        // In a git checkout the fallback yields the last commit; otherwise
        // the version is unknown. Both are acceptable here.
        self::assertMatchesRegularExpression(
            '/^\d{2}\.\d{2}\.\d{4} \([0-9a-f]+\)$|^unbekannt$/',
            Version::resolve($this->dir),
        );
    }

    public function testMissingStampFileFallsThrough(): void
    {
        self::assertMatchesRegularExpression(
            '/^\d{2}\.\d{2}\.\d{4} \([0-9a-f]+\)$|^unbekannt$/',
            Version::resolve($this->dir),
        );
    }
}
