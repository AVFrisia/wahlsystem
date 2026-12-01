<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;

/**
 * The kind of ballot a vote uses.
 *
 * The string values are part of the on-disk JSON format and of the HTML form
 * contract, so they must not change.
 */
enum VoteType: string
{
    case Grade = 'grade';
    case Binary = 'binary';
    case Text = 'text';

    /**
     * @throws InvalidInputException when the raw value is not a known type
     */
    public static function fromRequest(mixed $raw): self
    {
        return self::tryFrom(\is_string($raw) ? $raw : '')
            ?? throw new InvalidInputException('Unbekannte Wahlart.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Grade => 'Note',
            self::Binary => 'Dafür/Dagegen',
            self::Text => 'Text',
        };
    }

    /**
     * Normalises a submitted ballot value for this type.
     *
     * Anything that does not fit the type is rejected instead of being coerced,
     * which is what the old `boolval()`/`intval()` calls silently did.
     *
     * @return int|bool|null|string the value to persist (null = abstention)
     *
     * @throws InvalidInputException
     */
    public function parseBallot(mixed $raw): int|bool|null|string
    {
        if (!\is_string($raw) && !\is_int($raw)) {
            throw new InvalidInputException('Ungültige Stimme.');
        }

        $value = \is_string($raw) ? trim($raw) : $raw;

        return match ($this) {
            self::Grade => self::parseGrade($value),
            self::Binary => self::parseBinary($value),
            self::Text => self::parseText($value),
        };
    }

    private static function parseGrade(int|string $value): int
    {
        if (!\is_int($value) && !ctype_digit($value)) {
            throw new InvalidInputException('Bitte eine Note zwischen 1 und 5 wählen.');
        }

        $grade = (int) $value;

        if ($grade < self::MIN_GRADE || $grade > self::MAX_GRADE) {
            throw new InvalidInputException('Bitte eine Note zwischen 1 und 5 wählen.');
        }

        return $grade;
    }

    private static function parseBinary(int|string $value): ?bool
    {
        return match ((string) $value) {
            '1' => true,
            '0' => false,
            'NULL' => null,
            default => throw new InvalidInputException('Bitte mit Ja, Nein oder Enthaltung abstimmen.'),
        };
    }

    private static function parseText(int|string $value): string
    {
        $text = trim((string) $value);

        if ($text === '') {
            throw new InvalidInputException('Bitte eine Stimme eingeben.');
        }

        if (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new InvalidInputException(\sprintf('Die Stimme darf höchstens %d Zeichen lang sein.', self::MAX_TEXT_LENGTH));
        }

        // Control characters (other than plain line breaks) have no business in a ballot.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        if ($clean === null) {
            throw new InvalidInputException('Die Stimme enthält ungültige Zeichen.');
        }

        return trim($clean);
    }

    private const MIN_GRADE = 1;

    private const MAX_GRADE = 5;

    private const MAX_TEXT_LENGTH = 500;
}
