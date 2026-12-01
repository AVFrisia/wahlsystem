<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Ballot;
use App\Exception\InvalidInputException;
use App\Exception\VoteNotFoundException;
use App\Pin;
use App\Vote;
use App\VoteResults;
use App\VoteStore;
use App\VoteType;
use App\VotingService;
use PHPUnit\Framework\TestCase;

final class VotingServiceTest extends TestCase
{
    private string $dir;

    private VotingService $service;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/wahlsystem-service-' . bin2hex(random_bytes(6));
        $this->service = new VotingService(new VoteStore($this->dir));
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }

        if (is_dir($this->dir)) {
            @rmdir($this->dir);
        }
    }

    public function testCreateRequiresDescription(): void
    {
        $this->expectException(InvalidInputException::class);

        $this->service->createVote(Pin::fromRequest('0123'), '   ', VoteType::Grade);
    }

    public function testCreateRejectsOverlongDescription(): void
    {
        $this->expectException(InvalidInputException::class);

        $this->service->createVote(Pin::fromRequest('0123'), str_repeat('x', 121), VoteType::Grade);
    }

    public function testCastBallotStoresParsedValue(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Grade);

        $this->service->castBallot($pin, '4', 'session-1', 'ip-hash', 1234);

        $ballot = $this->service->get($pin)->ballots[0];

        self::assertSame(4, $ballot->contents);
        self::assertSame(1234, $ballot->time);
        self::assertSame('session-1', $ballot->sessionId);
        self::assertSame('ip-hash', $ballot->voterHash);
        self::assertTrue($this->service->hasVoted($pin, 'session-1'));
        self::assertFalse($this->service->hasVoted($pin, 'session-2'));
    }

    public function testSecondBallotFromSameSessionIsRejected(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Binary);
        $this->service->castBallot($pin, '1', 'session-1', 'hash');

        $this->expectException(InvalidInputException::class);
        $this->service->castBallot($pin, '0', 'session-1', 'hash');
    }

    public function testBallotOnUnknownVoteThrows(): void
    {
        $this->expectException(VoteNotFoundException::class);

        $this->service->castBallot(Pin::fromRequest('0123'), '1', 'session', 'hash');
    }

    public function testGetUnknownVoteThrows(): void
    {
        $this->expectException(VoteNotFoundException::class);

        $this->service->get(Pin::fromRequest('0123'));
    }

    public function testPurgeExpiredDelegatesToStore(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Text);
        touch($this->dir . '/0123.json', time() - 8 * 86400);

        self::assertSame(['0123'], $this->service->purgeExpired(7));
    }

    public function testBinaryResultsIgnoreAbstentions(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Binary);
        $this->service->castBallot($pin, '1', 'a', 'hash');
        $this->service->castBallot($pin, '1', 'b', 'hash');
        $this->service->castBallot($pin, '0', 'c', 'hash');
        $this->service->castBallot($pin, 'NULL', 'd', 'hash');

        $results = VoteResults::fromVote($this->service->get($pin));

        self::assertSame(4, $results->total);
        self::assertSame(3, $results->cast);
        self::assertSame(1, $results->abstentions);
        self::assertSame(2, $results->yes);
        self::assertSame(1, $results->no);
        self::assertSame('Dafür', $results->outcome);
    }

    public function testBinaryTieIsReportedAsDraw(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Binary);
        $this->service->castBallot($pin, '1', 'a', 'hash');
        $this->service->castBallot($pin, '0', 'b', 'hash');

        self::assertSame('Gleichstand', VoteResults::fromVote($this->service->get($pin))->outcome);
    }

    public function testGradeResultsAverageAndDistribution(): void
    {
        $pin = Pin::fromRequest('0123');
        $this->service->createVote($pin, 'Wahl', VoteType::Grade);
        $this->service->castBallot($pin, '1', 'a', 'hash');
        $this->service->castBallot($pin, '2', 'b', 'hash');
        $this->service->castBallot($pin, '3', 'c', 'hash');

        $results = VoteResults::fromVote($this->service->get($pin));

        self::assertSame(2.0, $results->averageGrade);
        self::assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 0, 5 => 0], $results->gradeDistribution);
    }

    public function testVoteSerialisationRoundTrips(): void
    {
        $vote = new Vote(
            Pin::fromRequest('0123'),
            'Wahl',
            VoteType::Binary,
            [new Ballot(1, 'hash', 'session', null)],
        );

        $restored = Vote::fromArray($vote->toArray());

        self::assertSame($vote->toArray(), $restored->toArray());
    }
}
