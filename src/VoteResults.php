<?php

declare(strict_types=1);

namespace App;

/**
 * Everything the results page needs, computed once in PHP rather than in Twig.
 */
final class VoteResults
{
    /**
     * @param list<Ballot>          $ballots
     * @param array<int, int>|null  $gradeDistribution note => count (grade votes only)
     */
    public function __construct(
        public readonly int $total,
        public readonly int $cast,
        public readonly int $abstentions,
        public readonly ?float $averageGrade,
        public readonly ?int $yes,
        public readonly ?int $no,
        public readonly string $outcome,
        public readonly ?array $gradeDistribution = [],
    ) {
    }

    public static function fromVote(Vote $vote): self
    {
        $castBallots = array_values(array_filter(
            $vote->ballots,
            static fn (Ballot $ballot): bool => !$ballot->isAbstention(),
        ));

        $total = \count($vote->ballots);
        $cast = \count($castBallots);
        $abstentions = $total - $cast;

        $averageGrade = null;
        $yes = null;
        $no = null;
        $outcome = self::ABSTENTION_LABEL;
        $distribution = null;

        switch ($vote->type) {
            case VoteType::Grade:
                $grades = array_map(static fn (Ballot $b): int => (int) $b->contents, $castBallots);

                if ($grades !== []) {
                    $averageGrade = round(array_sum($grades) / \count($grades), 2);
                    $outcome = \sprintf('Durchschnittsnote %s', self::formatGrade($averageGrade));
                }

                $distribution = array_fill(1, 5, 0);
                foreach ($grades as $grade) {
                    if ($grade >= 1 && $grade <= 5) {
                        $distribution[$grade]++;
                    }
                }
                break;

            case VoteType::Binary:
                $yes = 0;
                foreach ($castBallots as $ballot) {
                    if ($ballot->contents === true) {
                        $yes++;
                    }
                }

                $no = $cast - $yes;

                // Abstentions do not count towards the majority, they are reported separately.
                if ($cast > 0) {
                    if ($yes * 2 > $cast) {
                        $outcome = 'Dafür';
                    } elseif ($yes * 2 < $cast) {
                        $outcome = 'Dagegen';
                    } else {
                        $outcome = 'Gleichstand';
                    }
                } elseif ($abstentions > 0) {
                    $outcome = 'Nur Enthaltungen';
                }
                break;

            case VoteType::Text:
                $outcome = \sprintf('%d Stimmen', $cast);
                break;
        }

        return new self(
            $total,
            $cast,
            $abstentions,
            $averageGrade,
            $yes,
            $no,
            $outcome,
            $distribution,
        );
    }

    public static function formatGrade(float $grade): string
    {
        return number_format($grade, 1, ',', '.');
    }

    private const ABSTENTION_LABEL = 'Keine Stimme';
}
