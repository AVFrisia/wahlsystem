<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\InvalidInputException;
use App\Pin;
use App\VoteType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PinTest extends TestCase
{
    #[DataProvider('validPins')]
    public function testAcceptsFourDigits(string $raw): void
    {
        self::assertSame($raw, Pin::fromRequest($raw)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validPins(): iterable
    {
        yield 'zeros' => ['0000'];
        yield 'plain' => ['0520'];
        yield 'upper' => ['9999'];
    }

    #[DataProvider('invalidPins')]
    public function testRejectsAnythingElse(mixed $raw): void
    {
        $this->expectException(InvalidInputException::class);

        Pin::fromRequest($raw);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPins(): iterable
    {
        yield 'traversal' => ['../../etc/passwd'];
        yield 'relative' => ['../0520'];
        yield 'too short' => ['123'];
        yield 'too long' => ['12345'];
        yield 'letters' => ['12a4'];
        yield 'space' => [' 520'];
        yield 'sign' => ['-520'];
        yield 'null byte' => ["05\0"];
        yield 'not a string' => [520];
        yield 'missing' => [null];
        yield 'array' => [['0520']];
    }

    public function testGenerateProducesFourDigits(): void
    {
        for ($i = 0; $i < 50; $i++) {
            self::assertMatchesRegularExpression('/^\d{4}$/', Pin::generate()->value);
        }
    }

    public function testEquality(): void
    {
        self::assertTrue(Pin::fromRequest('0520')->equals(Pin::fromRequest('0520')));
        self::assertFalse(Pin::fromRequest('0520')->equals(Pin::fromRequest('0521')));
    }
}
