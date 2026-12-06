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
        private readonly Hasher $hasher,
    ) {
    }

    /**
     * Creates a new vote, recycling the PIN when a stale vote already owns it.
     *
     * @param int $recycleAfterDays how long a PIN stays reserved after the
     *        vote's last write (`WAHL_RETENTION_DAYS`); see VoteStore::create()
     *
     * @return Vote the vote as stored, with the PIN that is now valid — the
     *         submitted one unless a live vote owned it and a fresh one was drawn
     *
     * @throws InvalidInputException when the description is missing or too long
     */
    public function createVote(Pin $pin, mixed $rawDescription, VoteType $type, int $recycleAfterDays, ?int $now = null): Vote
    {
        $description = $this->cleanDescription($rawDescription);

        return $this->store->create(new Vote($pin, $description, $type), $recycleAfterDays, $now);
    }

    /**
     * @throws Exception\VoteNotFoundException
     */
    public function get(Pin $pin): Vote
    {
        return $this->store->load($pin);
    }

    /**
     * @param string $voterHash raw client identifier (e.g. the IP address); it is
     *                          pseudonymised here and never stored verbatim
     *
     * @throws Exception\VoteNotFoundException
     * @throws InvalidInputException when the ballot is malformed or already cast
     */
    public function castBallot(Pin $pin, mixed $rawBallot, string $sessionId, string $voterHash, ?int $now = null): void
    {
        // Session ids identify a voter across ballots and are as personal as the
        // address, so both are stored only as keyed hashes.
        $sessionIdHash = $this->hasher->hash($sessionId);
        $addressHash = $this->hasher->hash($voterHash);

        $this->store->update($pin, function (Vote $vote) use ($rawBallot, $sessionIdHash, $addressHash, $now): Vote {
            if ($vote->hasBallotFrom($sessionIdHash)) {
                throw new InvalidInputException('Für diese Wahl wurde bereits eine Stimme abgegeben.');
            }

            $ballot = new Ballot(
                $now ?? time(),
                $addressHash,
                $sessionIdHash,
                $vote->type->parseBallot($rawBallot),
            );

            return $vote->withBallot($ballot);
        });
    }

    public function hasVoted(Pin $pin, string $sessionId): bool
    {
        return $this->store->load($pin)->hasBallotFrom($this->hasher->hash($sessionId));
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

        // json_encode() refuses malformed UTF-8 entirely, which would turn a
        // bogus description into a server error on the write path.
        if (!mb_check_encoding($description, 'UTF-8')) {
            throw new InvalidInputException('Die Beschreibung enthält ungültige Zeichen.');
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            throw new InvalidInputException(
                \sprintf('Die Beschreibung darf höchstens %d Zeichen lang sein.', self::MAX_DESCRIPTION_LENGTH),
            );
        }

        // Control characters (other than plain line breaks) have no business
        // in a description either.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $description);

        if ($clean === null || trim($clean) === '') {
            throw new InvalidInputException('Die Beschreibung enthält ungültige Zeichen.');
        }

        return trim($clean);
    }
}
