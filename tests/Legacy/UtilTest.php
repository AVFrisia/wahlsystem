<?php

declare(strict_types=1);

namespace App\Tests\Legacy;

use PHPUnit\Framework\TestCase;

/**
 * Characterization tests for the pre-refactor procedural implementation.
 *
 * These pin down the behaviour that the rewrite must keep. `util.php` starts a
 * session and defines global functions, so it is loaded in a subprocess-safe
 * way: the file is included once per test run and the functions are called
 * through their global names.
 */
final class UtilTest extends TestCase
{
    /** @var non-empty-string */
    private string $previousTemp;

    protected function setUp(): void
    {
        require_once \dirname(__DIR__, 2) . '/util.php';

        $this->previousTemp = (string) sys_get_temp_dir();

        $sandbox = sys_get_temp_dir() . '/wahlsystem-legacy-' . bin2hex(random_bytes(6));
        mkdir($sandbox);
        putenv('TMPDIR=' . $sandbox);
    }

    protected function tearDown(): void
    {
        putenv('TMPDIR=' . $this->previousTemp);

        $sandbox = (string) getenv('TMPDIR');
        if ($sandbox !== $this->previousTemp && is_dir($sandbox)) {
            array_map('unlink', glob($sandbox . '/*.json') ?: []);
            rmdir($sandbox);
        }
    }

    public function testPinHasRequestedLengthAndOnlyDigits(): void
    {
        $pin = \pin(4);

        self::assertMatchesRegularExpression('/^\d{4}$/', $pin);
        self::assertSame(4, strlen($pin));
        self::assertMatchesRegularExpression('/^\d$/', \pin(1));
    }

    public function testInitializeVoteWritesExpectedStructure(): void
    {
        \initialize_vote('0123', 'Testwahl', 'binary');

        $path = \vote_path('0123');

        self::assertFileExists($path);
        self::assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        self::assertSame(
            ['pin' => '0123', 'description' => 'Testwahl', 'type' => 'binary', 'votes' => []],
            \get_vote('0123')
        );
    }

    public function testGetVoteReturnsNullForUnknownPin(): void
    {
        self::assertNull(\get_vote('9999'));
    }

    public function testAppendVoteParsesEachTypeLikeTheTemplateSends(): void
    {
        \initialize_vote('0001', 'Notenwahl', 'grade');
        \append_vote('0001', '3');
        self::assertSame(3, \get_vote('0001')['votes'][0]['contents']);

        \initialize_vote('0002', 'Ja/Nein', 'binary');
        \append_vote('0002', '1');
        \append_vote('0002', '0');
        \append_vote('0002', 'NULL');
        $contents = array_column(\get_vote('0002')['votes'], 'contents');
        self::assertSame([true, false, null], $contents);

        \initialize_vote('0003', 'Textwahl', 'text');
        \append_vote('0003', 'Hallo Wal');
        self::assertSame('Hallo Wal', \get_vote('0003')['votes'][0]['contents']);
    }

    public function testAppendedEntryContainsMetadataFields(): void
    {
        \initialize_vote('0004', 'Metadaten', 'text');
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        \append_vote('0004', 'x');

        $entry = \get_vote('0004')['votes'][0];

        self::assertArrayHasKey('time', $entry);
        self::assertSame(sha1('192.0.2.10'), $entry['ip']);
        self::assertArrayHasKey('session-id', $entry);
        self::assertSame('x', $entry['contents']);
    }

    public function testHasVotedIsTrueForCurrentSession(): void
    {
        \initialize_vote('0005', 'Doppelt', 'grade');
        self::assertFalse(\has_voted('0005'));

        \append_vote('0005', '2');
        self::assertTrue(\has_voted('0005'));
    }

    public function testGetMajDescribesTheRatio(): void
    {
        self::assertSame('Einstimmige Mehrheit', \getMaj(5, 5));
        self::assertSame('2/3 Mehrheit', \getMaj(4, 6));
    }
}
