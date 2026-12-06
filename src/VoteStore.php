<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;
use App\Exception\VoteNotFoundException;

/**
 * Persists votes as `<pin>.json` files in a single directory.
 *
 * Every read-modify-write cycle happens while holding the exclusive lock on
 * a `.lock` sidecar file in the storage directory. Locking the data file
 * itself is not enough here: the data file is replaced by `rename()` for crash
 * safety, and a process that opened the old inode before the rename then
 * reads stale content after acquiring the lock, silently discarding the
 * write it never saw. The sidecar is never replaced, so the lock reliably
 * covers the whole cycle. Mutations are written to a sibling temp file and
 * renamed into place so readers never observe a half-written document.
 */
final class VoteStore
{
    private const FILE_MODE = 0600;

    private const DIRECTORY_MODE = 0700;

    private const LOCK_FILE = '.lock';

    /** PIN regeneration attempts before giving up; the four-digit space makes this unreachable in practice. */
    private const MAX_CREATE_ATTEMPTS = 64;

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

        /** @var Vote $vote */
        $vote = $this->withLock(function () use ($path, $pin): Vote {
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                throw new VoteNotFoundException('Wahl nicht lesbar.');
            }

            try {
                $json = stream_get_contents($handle);
            } finally {
                fclose($handle);
            }

            if (!\is_string($json) || $json === '') {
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
        }, LOCK_SH);

        return $vote;
    }

    /**
     * Creates a new vote, recycling the PIN when it already belongs to a
     * stale vote.
     *
     * The decision happens inside the storage lock: a collision with a vote
     * whose file was modified within the retention window regenerates the PIN
     * and re-checks, while a collision with an older vote atomically replaces
     * the file — the stale Wahlgang is over, and its PIN is free again. The
     * returned vote carries the PIN that was actually stored, which is the
     * submitted one unless it was recycled.
     *
     * @param int $recycleAfterDays how long a PIN stays reserved after the
     *        vote's last write (`WAHL_RETENTION_DAYS`)
     *
     * @throws \RuntimeException when no free PIN is found or the file cannot be written
     */
    public function create(Vote $vote, int $recycleAfterDays, ?int $now = null): Vote
    {
        $this->withLock(function () use (&$vote, $recycleAfterDays, $now): void {
            $cutoff = ($now ?? time()) - $recycleAfterDays * 86400;

            for ($attempt = 0; $attempt < self::MAX_CREATE_ATTEMPTS; $attempt++) {
                $path = $this->pathFor($vote->pin);

                if (!is_file($path)) {
                    $this->createFile($path, $vote);

                    return;
                }

                $mtime = @filemtime($path);

                // A live vote owns this PIN: pick a fresh one and re-check.
                if ($mtime !== false && $mtime >= $cutoff) {
                    $vote = new Vote(Pin::generate(), $vote->description, $vote->type, []);

                    continue;
                }

                // The vote behind this PIN is older than the window: recycle it.
                $this->replaceAtomically($path, $vote);

                return;
            }

            throw new \RuntimeException('Kein freier PIN gefunden.');
        });

        return $vote;
    }

    /**
     * Exclusive fresh create: refuses to replace an existing file, so the
     * in-lock existence check stays the only collision oracle.
     */
    private function createFile(string $path, Vote $vote): void
    {
        $handle = @fopen($path, 'xb');

        // Any failure at this point is not a collision (that was checked
        // above while holding the lock) but a storage problem.
        if ($handle === false) {
            throw new \RuntimeException('Wahldatei konnte nicht angelegt werden: ' . $path);
        }

        try {
            chmod($path, self::FILE_MODE);

            if (fwrite($handle, self::encode($vote->toArray())) === false) {
                @unlink($path);
                throw new \RuntimeException('Wahldatei konnte nicht geschrieben werden: ' . $path);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Writes the vote to a sibling temp file and renames it over the target,
     * so readers never observe a half-written document.
     */
    private function replaceAtomically(string $path, Vote $vote): void
    {
        $tempPath = $path . '.tmp.' . bin2hex(random_bytes(4));

        if (file_put_contents($tempPath, self::encode($vote->toArray())) === false) {
            throw new \RuntimeException('Wahldatei konnte nicht geschrieben werden: ' . $tempPath);
        }

        chmod($tempPath, self::FILE_MODE);
        rename($tempPath, $path);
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

        $this->withLock(function () use ($path, $mutator): void {
            $handle = @fopen($path, 'rb');

            if ($handle === false) {
                throw new VoteNotFoundException('Wahl nicht gefunden.');
            }

            try {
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
                // never observe a half-written document. The lock lives on the
                // sidecar file, so replacing the data file is safe.
                $this->replaceAtomically($path, $updated);
            } finally {
                fclose($handle);
            }
        });
    }

    /**
     * Lists the votes that purgeOlderThan() would delete, without deleting them.
     *
     * @return list<string> PINs of the purgeable votes
     */
    public function listPurgeable(int $days, ?int $now = null): array
    {
        return $this->withLock(
            fn (): array => array_map(
                static fn (string $path): string => basename($path, '.json'),
                $this->findPurgeable($days, $now),
            ),
            LOCK_SH,
        );
    }

    /**
     * Deletes votes older than the given number of days.
     *
     * A vote's age is the mtime of its file, which is updated with every
     * ballot, so a vote is deleted once nobody has voted on it (and it has
     * not been created) for that long.
     *
     * @return list<string> PINs of the deleted votes
     */
    public function purgeOlderThan(int $days, ?int $now = null): array
    {
        return $this->withLock(function () use ($days, $now): array {
            $deleted = [];

            foreach ($this->findPurgeable($days, $now) as $path) {
                $deleted[] = basename($path, '.json');
                unlink($path);
            }

            return $deleted;
        });
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Runs an operation while holding the storage lock.
     *
     * The lock is a `.lock` sidecar file that is never renamed or deleted, so
     * it serialises every writer and reader deterministically. It is a
     * dotfile on purpose: the purge glob only matches `*.json`.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function withLock(callable $operation, int $mode = LOCK_EX)
    {
        $this->ensureDirectory();

        $lockPath = $this->directory . DIRECTORY_SEPARATOR . self::LOCK_FILE;
        $handle = @fopen($lockPath, 'c');

        if ($handle === false) {
            throw new \RuntimeException('Speichersperre konnte nicht geöffnet werden: ' . $lockPath);
        }

        try {
            @chmod($lockPath, self::FILE_MODE);

            if (!flock($handle, $mode)) {
                throw new \RuntimeException('Speichersperre konnte nicht angefordert werden: ' . $lockPath);
            }

            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return list<string> paths of the purgeable vote files
     */
    private function findPurgeable(int $days, ?int $now): array
    {
        // A non-positive window would purge everything, including votes that
        // were just created; refuse it instead.
        if ($days < 1) {
            return [];
        }

        $cutoff = ($now ?? time()) - $days * 86400;
        $paths = [];

        foreach (glob($this->directory . '/*.json') ?: [] as $path) {
            $mtime = @filemtime($path);

            if ($mtime === false || $mtime >= $cutoff) {
                continue;
            }

            $paths[] = $path;
        }

        return $paths;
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
