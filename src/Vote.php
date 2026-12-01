<?php

declare(strict_types=1);

namespace App;

/**
 * A vote (Wahlgang): its metadata plus every ballot cast for it.
 */
final class Vote
{
    /**
     * @param list<Ballot> $ballots
     */
    public function __construct(
        public readonly Pin $pin,
        public readonly string $description,
        public readonly VoteType $type,
        public readonly array $ballots = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $ballots = [];

        foreach (\is_array($data['votes'] ?? null) ? $data['votes'] : [] as $rawBallot) {
            if (\is_array($rawBallot)) {
                $ballots[] = Ballot::fromArray($rawBallot);
            }
        }

        return new self(
            Pin::fromRequest($data['pin'] ?? null),
            (string) ($data['description'] ?? ''),
            VoteType::fromRequest($data['type'] ?? null),
            $ballots,
        );
    }

    /**
     * @return array{pin: string, description: string, type: string, votes: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'pin' => $this->pin->value,
            'description' => $this->description,
            'type' => $this->type->value,
            'votes' => array_map(static fn (Ballot $ballot): array => $ballot->toArray(), $this->ballots),
        ];
    }

    public function withBallot(Ballot $ballot): self
    {
        return new self($this->pin, $this->description, $this->type, [...$this->ballots, $ballot]);
    }

    public function hasBallotFrom(string $sessionId): bool
    {
        foreach ($this->ballots as $ballot) {
            if (hash_equals($ballot->sessionId, $sessionId)) {
                return true;
            }
        }

        return false;
    }
}
