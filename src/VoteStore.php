<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;
use App\Exception\VoteNotFoundException;

/**
 * Persists votes as `<pin>.json` files in a single directory.
 *
 * Every read-modify-write cycle happens under an exclusive `flock()`, which the
 * previous implementation did not do: it read the file, appended in memory and
 * only locked during the final write, so two simultaneous ballots could lose
 * one another.
 */
final class VoteStore
{
    private const FILE_MODE = 0600;

    private const DIRECTORY_MODE = 0700;

    public function __construct(
        private readonly string $directory,
    ) {
    }

    public function exists(Pin $pin): bool
    {
        return is_file($this->pathFor($pin));
    }

    /**
     * @throws VoteNotFoundException when no vote is stored for the PIN
     */
    public function load(Pin $pin): Vote
    {
        $path = $this->pathFor($pin);

        if (!is_file($path)) {
            throw new VoteNotFoundException('Wahl nicht gefunden.');
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new VoteNotFoundException('Wahl nicht lesbar.');
        }

        try {
            flock($handle, LOCK_SH);
            $json = stream_get_contents($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        if ($json === false || $json === '') {
            throw new VoteNotFoundException('Wahl nicht lesbar.');
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($json, true);

        if (!\is_array($data)) {
            throw new VoteNotFoundException('Wahl nicht lesbar.');
        }

        $vote = Vote::fromArray($data);

        if (!$vote->pin->equals($pin)) {
            throw new VoteNotFoundException('Wahl nicht lesbar.');
        }

        return $vote;
    }

    /**
     * Creates a new vote. Refuses to overwrite an existing PIN.
     *
     * @throws InvalidInputException when the PIN is already taken
     */
    public function create(Vote $vote): void
    {
        $this->ensureDirectory();

        $path = $this->pathFor($vote->pin);
        $handle = @fopen($path, 'xb');

        if ($handle === false) {
            throw new InvalidInputException('Dieser PIN ist bereits vergeben. Bitte die Seite neu laden.');
        }

        try {
            chmod($path, self::FILE_MODE);
            fwrite($handle, self::encode($vote->toArray()));
        } finally {
            fclose($handle);
        }
    }

    /**
     * Appends a ballot atomically.
     *
     * @param callable(Vote): (Vote|null) $mutator receives the locked vote and
     *        returns the updated vote, or null when nothing should be written
     *
     * @throws VoteNotFoundException
     */
    public function update(Pin $pin, callable $mutator): void
    {
        $path = $this->pathFor($pin);
        $handle = @fopen($path, 'r+b');

        if ($handle === false) {
            throw new VoteNotFoundException('Wahl nicht gefunden.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new VoteNotFoundException('Wahl gesperrt.');
            }

            $json = stream_get_contents($handle);
            /** @var array<string, mixed>|null $data */
            $data = \is_string($json) ? json_decode($json, true) : null;

            if (!\is_array($data)) {
                throw new VoteNotFoundException('Wahl nicht lesbar.');
            }

            $current = Vote::fromArray($data);
            $updated = $mutator($current);

            if ($updated === null) {
                return;
            }

            // Write to a sibling temp file and rename it into place so readers
            // never observe a half-written document.
            $tempPath = $path . '.tmp.' . bin2hex(random_bytes(4));
            file_put_contents($tempPath, self::encode($updated->toArray()));
            chmod($tempPath, self::FILE_MODE);
            rename($tempPath, $path);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Deletes votes whose newest ballot is older than the given number of days.
     *
     * Votes without any ballot are removed once the file itself is that old,
     * so a vote that was never used does not linger forever either.
     *
     * @return list<string> PINs of the deleted votes
     */
    public function purgeOlderThan(int $days, ?int $now = null): array
    {
        $now ??= time();
        $cutoff = $now - $days * 86400;
        $deleted = [];

        foreach (glob($this->directory . '/*.json') ?: [] as $path) {
            $mtime = @filemtime($path);

            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }

            $pin = basename($path, '.json');
            unlink($path);
            $deleted[] = $pin;
        }

        return $deleted;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    private function pathFor(Pin $pin): string
    {
        $path = $this->directory . DIRECTORY_SEPARATOR . $pin->value . '.json';

        // Belt and braces: even though Pin only allows four digits, assert that
        // the resolved path stays inside the storage directory.
        $realDirectory = realpath($this->directory);

        if ($realDirectory === false) {
            return $path;
        }

        $resolved = realpath($path);
        $realPath = $resolved !== false ? $resolved : $realDirectory . DIRECTORY_SEPARATOR . $pin->value . '.json';

        if (!str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR)) {
            throw new InvalidInputException('Ungültiger PIN.');
        }

        return $realPath;
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }

        if (!mkdir($this->directory, self::DIRECTORY_MODE, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Speicherverzeichnis konnte nicht angelegt werden: ' . $this->directory);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    }
}
