<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Ballot;
use PHPUnit\Framework\TestCase;

final class BallotTest extends TestCase
{
    public function testFromArrayKeepsSupportedContents(): void
    {
        self::assertSame(2, Ballot::fromArray(['contents' => 2])->contents);
        self::assertTrue(Ballot::fromArray(['contents' => true])->contents);
        self::assertFalse(Ballot::fromArray(['contents' => false])->contents);
        self::assertNull(Ballot::fromArray(['contents' => null])->contents);
        self::assertSame('Text', Ballot::fromArray(['contents' => 'Text'])->contents);
    }

    public function testFromArrayNormalisesUnknownContentsToAbstention(): void
    {
        self::assertTrue(Ballot::fromArray(['contents' => 2.5])->isAbstention());
        self::assertTrue(Ballot::fromArray([])->isAbstention());
    }

    public function testFromArrayDefaultsMissingMetadata(): void
    {
        $ballot = Ballot::fromArray(['contents' => 1]);

        self::assertSame(0, $ballot->time);
        self::assertSame('', $ballot->voterHash);
        self::assertSame('', $ballot->sessionId);
    }

    public function testToArrayMatchesTheOnDiskFormat(): void
    {
        $ballot = new Ballot(1618270119, '6457baf4', '26b1521e', 2);

        self::assertSame([
            'time' => 1618270119,
            'ip' => '6457baf4',
            'session-id' => '26b1521e',
            'contents' => 2,
        ], $ballot->toArray());
    }
}
