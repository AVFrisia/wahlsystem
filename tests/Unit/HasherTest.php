<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\InvalidInputException;
use App\Hasher;
use PHPUnit\Framework\TestCase;

final class HasherTest extends TestCase
{
    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wahlsystem-hasher-' . bin2hex(random_bytes(6));
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{.hash-key,*}', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if (is_dir($this->dir)) {
            @rmdir($this->dir);
        }
    }

    public function testHashesAreDeterministicAndHex(): void
    {
        $hasher = new Hasher(str_repeat('k', 32));

        $first = $hasher->hash('203.0.113.9');

        self::assertSame($first, $hasher->hash('203.0.113.9'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first);
        self::assertNotSame($first, $hasher->hash('203.0.113.10'));
    }

    public function testDifferentKeysProduceDifferentHashes(): void
    {
        $a = (new Hasher(str_repeat('a', 32)))->hash('203.0.113.9');
        $b = (new Hasher(str_repeat('b', 32)))->hash('203.0.113.9');

        self::assertNotSame($a, $b);
    }

    public function testGeneratedKeyIsPersistedWithRestrictivePermissions(): void
    {
        $hasher = Hasher::fromStorage($this->dir);
        $keyFile = $this->dir . '/.hash-key';

        self::assertFileExists($keyFile);
        $perms = fileperms($keyFile);
        self::assertNotFalse($perms);
        self::assertSame(0600, $perms & 0777);

        // A fresh instance must reuse the stored key, otherwise every request
        // would compute different hashes and voting twice could not be detected.
        $second = Hasher::fromStorage($this->dir);

        self::assertSame($hasher->hash('203.0.113.9'), $second->hash('203.0.113.9'));
    }

    public function testConfiguredKeyTakesPrecedenceOverStoredFile(): void
    {
        Hasher::fromStorage($this->dir);

        $configured = Hasher::fromStorage($this->dir, str_repeat('c', 32));
        $stored = Hasher::fromStorage($this->dir);

        self::assertNotSame($configured->hash('203.0.113.9'), $stored->hash('203.0.113.9'));
    }

    public function testRejectsEmptyValues(): void
    {
        $this->expectException(InvalidInputException::class);

        (new Hasher(str_repeat('k', 32)))->hash('   ');
    }

    public function testRejectsWeakConfiguredKey(): void
    {
        $this->expectException(\RuntimeException::class);

        Hasher::fromStorage($this->dir, 'kurzer-schluessel');
    }

    public function testAcceptsSixtyFourHexCharacterKey(): void
    {
        $hex = bin2hex(random_bytes(32));
        $configured = Hasher::fromStorage($this->dir, $hex);

        // The configured key must be used verbatim, like any other valid key.
        self::assertSame((new Hasher($hex))->hash('203.0.113.9'), $configured->hash('203.0.113.9'));
    }
}
