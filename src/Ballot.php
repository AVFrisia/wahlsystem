<?php

declare(strict_types=1);

namespace App;

/**
 * A single submitted ballot.
 *
 * The array shape is the on-disk format and must stay backwards compatible with
 * vote files written by older versions of the application.
 */
final class Ballot
{
    /**
     * @param int|bool|null|string $contents null marks an abstention
     */
    public function __construct(
        public readonly int $time,
        public readonly string $voterHash,
        public readonly string $sessionId,
        public readonly int|bool|null|string $contents,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $contents = $data['contents'] ?? null;

        return new self(
            (int) ($data['time'] ?? 0),
            (string) ($data['ip'] ?? ''),
            (string) ($data['session-id'] ?? ''),
            \is_int($contents) || \is_bool($contents) || \is_string($contents) ? $contents : null,
        );
    }

    /**
     * @return array{time: int, ip: string, session-id: string, contents: int|bool|null|string}
     */
    public function toArray(): array
    {
        return [
            'time' => $this->time,
            'ip' => $this->voterHash,
            'session-id' => $this->sessionId,
            'contents' => $this->contents,
        ];
    }

    public function isAbstention(): bool
    {
        return $this->contents === null;
    }
}
