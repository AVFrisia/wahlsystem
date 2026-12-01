<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\InvalidInputException;
use App\VoteType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VoteTypeTest extends TestCase
{
    public function testParsesKnownValues(): void
    {
        self::assertSame(VoteType::Grade, VoteType::fromRequest('grade'));
        self::assertSame(VoteType::Binary, VoteType::fromRequest('binary'));
        self::assertSame(VoteType::Text, VoteType::fromRequest('text'));
    }

    public function testRejectsUnknownType(): void
    {
        $this->expectException(InvalidInputException::class);

        VoteType::fromRequest('ranking');
    }

    #[DataProvider('gradeBallots')]
    public function testParsesGrades(mixed $raw, int $expected): void
    {
        self::assertSame($expected, VoteType::Grade->parseBallot($raw));
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function gradeBallots(): iterable
    {
        yield 'one' => ['1', 1];
        yield 'five' => ['5', 5];
        yield 'whitespace' => [' 3 ', 3];
        yield 'int' => [4, 4];
    }

    #[DataProvider('invalidGrades')]
    public function testRejectsInvalidGrades(mixed $raw): void
    {
        $this->expectException(InvalidInputException::class);

        VoteType::Grade->parseBallot($raw);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidGrades(): iterable
    {
        yield 'zero' => ['0'];
        yield 'six' => ['6'];
        yield 'negative' => ['-1'];
        yield 'float string' => ['2.5'];
        yield 'word' => ['gut'];
        yield 'empty' => [''];
        yield 'array' => [['3']];
    }

    #[DataProvider('binaryBallots')]
    public function testParsesBinary(string $raw, ?bool $expected): void
    {
        self::assertSame($expected, VoteType::Binary->parseBallot($raw));
    }

    /**
     * @return iterable<string, array{string, ?bool}>
     */
    public static function binaryBallots(): iterable
    {
        yield 'yes' => ['1', true];
        yield 'no' => ['0', false];
        yield 'abstention' => ['NULL', null];
    }

    #[DataProvider('invalidBinary')]
    public function testRejectsInvalidBinary(mixed $raw): void
    {
        $this->expectException(InvalidInputException::class);

        VoteType::Binary->parseBallot($raw);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidBinary(): iterable
    {
        yield 'two' => ['2'];
        yield 'lowercase null' => ['null'];
        yield 'word' => ['maybe'];
        yield 'empty' => [''];
    }

    public function testParsesText(): void
    {
        self::assertSame('Hallo Wal', VoteType::Text->parseBallot('  Hallo Wal  '));
        self::assertSame("Zeile 1\nZeile 2", VoteType::Text->parseBallot("Zeile 1\nZeile 2"));
        self::assertSame('AB', VoteType::Text->parseBallot("A\x07B"));
    }

    public function testRejectsEmptyText(): void
    {
        $this->expectException(InvalidInputException::class);

        VoteType::Text->parseBallot('   ');
    }

    public function testRejectsOverlongText(): void
    {
        $this->expectException(InvalidInputException::class);

        VoteType::Text->parseBallot(str_repeat('a', 501));
    }
}
