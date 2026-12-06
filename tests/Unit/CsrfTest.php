<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\InvalidInputException;
use App\Http\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    #[\Override]
    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testTokenIsGeneratedOncePerSession(): void
    {
        $first = Csrf::token();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        self::assertSame($first, Csrf::token(), 'a second call must not rotate the token');
    }

    public function testValidSubmittedTokenPasses(): void
    {
        $token = Csrf::token();

        try {
            Csrf::assertValid($token);
        } catch (InvalidInputException $e) {
            self::fail('the matching token must be accepted: ' . $e->getMessage());
        }

        self::assertTrue(true, 'the matching token was accepted');
    }

    public function testWrongTokenIsRejected(): void
    {
        $this->expectException(InvalidInputException::class);

        Csrf::assertValid(str_rot13(Csrf::token()));
    }

    public function testMissingTokenOrMissingSessionIsRejected(): void
    {
        $this->expectException(InvalidInputException::class);

        Csrf::assertValid(null);
    }
}
