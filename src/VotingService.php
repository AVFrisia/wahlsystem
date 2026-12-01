<?php

declare(strict_types=1);

namespace App;

use App\Exception\InvalidInputException;

/**
 * Use cases of the voting system, independent of HTTP and templating.
 */
final class VotingService
{
    private const MAX_DESCRIPTION_LENGTH = 120;

    public function __construct(
        private readonly VoteStore $store,
    ) {
    }

    /**
     * @throws InvalidInputException when the description is missing or too long
     */
    public function createVote(Pin $pin, mixed $rawDescription, VoteType $type): Vote
    {
        $description = $this->cleanDescription($rawDescription);
        $vote = new Vote($pin, $description, $type);
        $this->store->create($vote);

        return $vote;
    }

    /**
     * @throws Exception\VoteNotFoundException
     */
    public function get(Pin $pin): Vote
    {
        return $this->store->load($pin);
    }

    /**
     * @throws Exception\VoteNotFoundException
     * @throws InvalidInputException when the ballot is malformed or already cast
     */
    public function castBallot(Pin $pin, mixed $rawBallot, string $sessionId, string $voterHash, ?int $now = null): void
    {
        $this->store->update($pin, function (Vote $vote) use ($rawBallot, $sessionId, $voterHash, $now): Vote {
            if ($vote->hasBallotFrom($sessionId)) {
                throw new InvalidInputException('Für diese Wahl wurde bereits eine Stimme abgegeben.');
            }

            $ballot = new Ballot(
                $now ?? time(),
                $voterHash,
                $sessionId,
                $vote->type->parseBallot($rawBallot),
            );

            return $vote->withBallot($ballot);
        });
    }

    public function hasVoted(Pin $pin, string $sessionId): bool
    {
        return $this->store->load($pin)->hasBallotFrom($sessionId);
    }

    /**
     * Deletes votes whose last ballot is older than the retention period.
     *
     * @return list<string>
     */
    public function purgeExpired(int $retentionDays, ?int $now = null): array
    {
        return $this->store->purgeOlderThan($retentionDays, $now);
    }

    /**
     * @throws InvalidInputException
     */
    private function cleanDescription(mixed $raw): string
    {
        $description = trim(\is_string($raw) ? $raw : '');

        if ($description === '') {
            throw new InvalidInputException('Bitte eine Beschreibung angeben.');
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new InvalidInputException(
                \sprintf('Die Beschreibung darf höchstens %d Zeichen lang sein.', self::MAX_DESCRIPTION_LENGTH),
            );
        }

        return $description;
    }
}
