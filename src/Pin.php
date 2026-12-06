<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;

/**
 * A ballot identifier: exactly four decimal digits.
 *
 * Validating here is what closes the path-traversal hole of the old code,
 * where the raw `pin` request parameter was concatenated into a file path.
 */
final class Pin
{
    public const LENGTH = 4;

    private function __construct(
        public readonly string $value,
    ) {
    }

    /**
     * @throws InvalidInputException
     */
    public static function fromRequest(mixed $raw): self
    {
        if (!\is_string($raw) || \strlen($raw) !== self::LENGTH || !ctype_digit($raw)) {
            throw new InvalidInputException('Der PIN muss aus vier Ziffern bestehen.');
        }

        return new self($raw);
    }

    public static function generate(): self
    {
        $pin = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $pin .= (string) random_int(0, 9);
        }

        return new self($pin);
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->value, $other->value);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
