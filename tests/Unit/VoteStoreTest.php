<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exception\VoteNotFoundException;
use App\Pin;
use App\VoteStore;
use PHPUnit\Framework\TestCase;

final class VoteStoreTest extends TestCase
{
    private string $dir;

    private VoteStore $store;

    private static function fileMode(string $path): string
    {
        $perms = fileperms($path);
        self::assertNotFalse($perms);

        return substr(sprintf('%o', $perms), -4);
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wahlsystem-store-' . bin2hex(random_bytes(6));
        $this->store = new VoteStore($this->dir);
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

    public function testCreateWritesRoundedJsonWithRestrictivePermissions(): void
    {
        $vote = new \App\Vote(Pin::fromRequest('0123'), 'Test', \App\VoteType::Binary);
        $this->store->create($vote, 7);

        $path = $this->dir . '/0123.json';

        self::assertFileExists($path);
        self::assertSame('0600', self::fileMode($path));
        self::assertSame(
            ['pin' => '0123', 'description' => 'Test', 'type' => 'binary', 'votes' => []],
            json_decode((string) file_get_contents($path), true),
        );
    }

    public function testCreateRegeneratesPinOnRecentCollision(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Binary), 7);

        $recycled = $this->store->create(new \App\Vote($pin, 'Zweiter', \App\VoteType::Grade), 7);

        self::assertMatchesRegularExpression('/^\d{4}$/', $recycled->pin->value);
        self::assertNotSame('0123', $recycled->pin->value);
        self::assertFileExists($this->dir . '/' . $recycled->pin->value . '.json');
        // The live vote keeps its file untouched.
        self::assertSame('Test', $this->store->load($pin)->description);
    }

    public function testCreateOverwritesStaleVote(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Alt', \App\VoteType::Text), 7);
        $this->store->update($pin, static fn (\App\Vote $vote) => $vote->withBallot(new \App\Ballot(100, 'hash', 'session-a', 2)));

        $now = 1_000_000;
        $path = $this->dir . '/0123.json';
        // Simulate a vote whose last write happened eight days ago.
        touch($path, $now - 8 * 86400);

        $recycled = $this->store->create(new \App\Vote($pin, 'Neu', \App\VoteType::Grade), 7, $now);

        self::assertSame('0123', $recycled->pin->value);
        $stored = $this->store->load($pin);
        self::assertSame('Neu', $stored->description);
        self::assertSame(\App\VoteType::Grade, $stored->type);
        self::assertCount(0, $stored->ballots, 'the stale vote is replaced, not appended to');
        self::assertSame('0600', self::fileMode($path));
    }

    public function testCreateTreatsWindowBoundaryAsLive(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);

        $now = 1_000_000;
        touch($this->dir . '/0123.json', $now - 7 * 86400);

        // Exactly at the cutoff the vote still counts as live.
        $recycled = $this->store->create(new \App\Vote($pin, 'Zweiter', \App\VoteType::Grade), 7, $now);

        self::assertNotSame('0123', $recycled->pin->value);
        self::assertSame('Test', $this->store->load($pin)->description);
    }

    public function testLoadOfUnknownPinThrows(): void
    {
        $this->expectException(VoteNotFoundException::class);

        $this->store->load(Pin::fromRequest('0123'));
    }

    public function testLoadOfCorruptFileThrows(): void
    {
        mkdir($this->dir, 0700, true);
        file_put_contents($this->dir . '/0123.json', '{ not json');

        $this->expectException(VoteNotFoundException::class);

        $this->store->load(Pin::fromRequest('0123'));
    }

    public function testLoadRejectsMismatchedPin(): void
    {
        mkdir($this->dir, 0700, true);
        file_put_contents($this->dir . '/0123.json', json_encode(['pin' => '9999', 'description' => 'x', 'type' => 'text', 'votes' => []], JSON_THROW_ON_ERROR));

        $this->expectException(VoteNotFoundException::class);

        $this->store->load(Pin::fromRequest('0123'));
    }

    public function testUpdateAppendsAndKeepsHistory(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Grade), 7);

        $this->store->update($pin, static fn (\App\Vote $vote) => $vote->withBallot(new \App\Ballot(100, 'hash', 'session-a', 2)));
        $this->store->update($pin, static fn (\App\Vote $vote) => $vote->withBallot(new \App\Ballot(200, 'hash', 'session-b', 4)));

        $stored = $this->store->load($pin);

        self::assertCount(2, $stored->ballots);
        self::assertSame([2, 4], array_map(static fn ($b) => $b->contents, $stored->ballots));
    }

    public function testUpdateWithNullMutatorLeavesFileUntouched(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);

        $this->store->update($pin, static fn () => null);

        self::assertCount(0, $this->store->load($pin)->ballots);
    }

    public function testUpdateOnMissingVoteThrows(): void
    {
        $this->expectException(VoteNotFoundException::class);

        $this->store->update(Pin::fromRequest('0123'), static fn ($v) => $v);
    }

    public function testPurgeRemovesOnlyOldVotes(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);

        $now = 1_000_000;
        // Simulate a file that has not been touched for nine days.
        touch($this->dir . '/0123.json', $now - 9 * 86400);

        self::assertSame(['0123'], $this->store->purgeOlderThan(7, $now));
        self::assertFileDoesNotExist($this->dir . '/0123.json');
    }

    public function testPurgeKeepsRecentVotes(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);

        $now = time();

        self::assertSame([], $this->store->purgeOlderThan(7, $now));
        self::assertFileExists($this->dir . '/0123.json');
    }

    public function testPurgeRefusesNonPositiveDayWindow(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);
        touch($this->dir . '/0123.json', 0);

        // A zero or negative window would purge everything at once.
        self::assertSame([], $this->store->purgeOlderThan(0));
        self::assertFileExists($this->dir . '/0123.json');
    }

    public function testPurgeLeavesLockFileAndTempFilesAlone(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);
        touch($this->dir . '/0123.json', 0);

        self::assertFileExists($this->dir . '/.lock');

        $this->store->purgeOlderThan(7);

        self::assertFileExists($this->dir . '/.lock', 'the purge glob must never match dotfiles');
        self::assertFileDoesNotExist($this->dir . '/0123.json');
    }

    public function testListPurgeableReportsWithoutDeleting(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->store->create(new \App\Vote($pin, 'Test', \App\VoteType::Text), 7);
        $path = $this->dir . '/0123.json';

        touch($path, 1000);

        self::assertSame(['0123'], $this->store->listPurgeable(7, 1000 + 8 * 86400));
        self::assertFileExists($path, 'listPurgeable() must not delete');
        self::assertSame([], $this->store->listPurgeable(7, 1000 + 6 * 86400));
    }
}
