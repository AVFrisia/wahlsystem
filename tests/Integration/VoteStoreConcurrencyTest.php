<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Ballot;
use App\Pin;
use App\Vote;
use App\VoteStore;
use App\VoteType;
use PHPUnit\Framework\TestCase;

/**
 * Regression test for a lost-update race: the store used to flock() the data
 * file itself and then replace it via rename(). A process that had opened the
 * old inode before the rename read stale bytes after acquiring the lock and
 * then silently destroyed the committed ballot it never saw. All readers and
 * writers now serialise on a `.lock` sidecar file, so every ballot survives.
 */
final class VoteStoreConcurrencyTest extends TestCase
{
    private const WORKERS = 24;

    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wahlsystem-race-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        // Include dotfiles (.lock); is_file() skips '.' and '..'.
        foreach (glob($this->dir . '/{*,.*}', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if (is_dir($this->dir)) {
            @rmdir($this->dir);
        }
    }

    public function testAllConcurrentBallotsSurvive(): void
    {
        if (\PHP_BINARY === '' || !\function_exists('proc_open')) {
            self::markTestSkipped('this test needs the PHP binary and proc_open()');
        }

        $root = \dirname(__DIR__, 2);

        if (!\is_file($root . '/vendor/autoload.php')) {
            self::markTestSkipped('vendor/ not installed');
        }

        $pin = Pin::fromRequest('0123');
        $store = new VoteStore($this->dir);
        $store->create(new Vote($pin, 'Race', VoteType::Text), 7);

        $processes = [];
        $allPipes = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $workerPipes = [];
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/worker.php', $root, $this->dir, 'session-' . $i],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $workerPipes,
            );

            self::assertIsResource($process);

            $processes[] = $process;
            $allPipes[] = $workerPipes;
        }

        // Drain the workers; they each write nothing but an exit status.
        foreach ($allPipes as $workerPipes) {
            \fclose($workerPipes[0]);
            \stream_get_contents($workerPipes[1]);
            \stream_get_contents($workerPipes[2]);
            \fclose($workerPipes[1]);
            \fclose($workerPipes[2]);
        }

        foreach ($processes as $process) {
            self::assertSame(0, proc_close($process), 'a worker failed to store its ballot');
        }

        $ballots = $store->load($pin)->ballots;

        self::assertCount(self::WORKERS, $ballots, 'ballots were lost to a concurrent write');
        self::assertCount(
            self::WORKERS,
            array_unique(array_map(static fn (Ballot $ballot): string => $ballot->sessionId, $ballots)),
        );
    }
}
