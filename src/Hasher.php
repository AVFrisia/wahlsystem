<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;

/**
 * Irreversibly pseudonymises personal data before it is written to disk.
 *
 * A plain `sha1()` of an IP address is not anonymisation: the IPv4 space is
 * small enough to brute-force in seconds. Every value is therefore keyed with a
 * server-side secret (HMAC-SHA256) and truncated, so a hash from a vote file
 * cannot be traced back to an address without that secret.
 *
 * The key comes from `WAHL_HASH_KEY`. If it is not set, a random key is
 * generated once and stored in `<WAHL_STORAGE_DIR>/.hash-key` (mode 0600).
 */
final class Hasher
{
    private const KEY_BYTES = 32;

    private const KEY_FILE = '.hash-key';

    private const HASH_BYTES = 16;

    /** Shorter keys would be brute-forceable, defeating the whole point. */
    private const MIN_KEY_LENGTH = 32;

    public function __construct(
        private readonly string $key,
    ) {
    }

    /**
     * @param string $storageDir where to keep the generated key when none is configured
     *
     * @throws \RuntimeException when no key can be established
     */
    public static function fromStorage(string $storageDir, ?string $configuredKey = null): self
    {
        if ($configuredKey !== null && $configuredKey !== '') {
            if (\strlen($configuredKey) < self::MIN_KEY_LENGTH) {
                throw new \RuntimeException(
                    'WAHL_HASH_KEY muss mindestens ' . self::MIN_KEY_LENGTH . ' Zeichen lang sein, '
                    . 'sonst ließe sich die Pseudonymisierung durch Brute-Force brechen.',
                );
            }

            return new self($configuredKey);
        }

        $keyFile = $storageDir . DIRECTORY_SEPARATOR . self::KEY_FILE;

        if (is_file($keyFile)) {
            $key = trim((string) file_get_contents($keyFile));

            if (\strlen($key) >= self::MIN_KEY_LENGTH) {
                return new self($key);
            }
        }

        if (!is_dir($storageDir) && !mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
            throw new \RuntimeException('Speicherverzeichnis konnte nicht angelegt werden: ' . $storageDir);
        }

        $key = bin2hex(random_bytes(self::KEY_BYTES));

        // Exclusive create: if two requests race, the loser re-reads the winner's key.
        $handle = @fopen($keyFile, 'xb');

        if ($handle === false) {
            // The winner may not have finished writing when we first looked;
            // give its content a moment to become complete before giving up.
            for ($attempt = 0; $attempt < 20; $attempt++) {
                $existing = trim((string) @file_get_contents($keyFile));

                if (\strlen($existing) >= self::MIN_KEY_LENGTH) {
                    return new self($existing);
                }

                usleep(5000);
            }

            throw new \RuntimeException('Hash-Schlüssel konnte nicht angelegt werden: ' . $keyFile);
        }

        try {
            chmod($keyFile, 0600);

            if (fwrite($handle, $key) === false) {
                throw new \RuntimeException('Hash-Schlüssel konnte nicht geschrieben werden: ' . $keyFile);
            }
        } finally {
            fclose($handle);
        }

        return new self($key);
    }

    /**
     * Keyed, truncated digest of a value.
     *
     * @throws InvalidInputException when the value is empty
     */
    public function hash(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidInputException('Leere Angabe kann nicht anonymisiert werden.');
        }

        // Psalm's TaintedHardcodedSecret rule (psalm.dev/398) traces any key
        // written in the code — our test fixtures construct Hasher with literal
        // keys — into this sink. The production key never comes from the code:
        // it is configured via WAHL_HASH_KEY or generated into .hash-key.
        /** @psalm-suppress TaintedHardcodedSecret */
        return substr(hash_hmac('sha256', $value, $this->key), 0, self::HASH_BYTES * 2);
    }
}
