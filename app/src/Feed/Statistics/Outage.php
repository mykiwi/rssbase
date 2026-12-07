<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

use App\Feed\FeedFailure;

/**
 * Days in a row when a reading of a feed failed. A day read without a failure, or not read, ends it.
 */
final readonly class Outage
{
    /**
     * @param list<FeedFailure> $failures the kinds of its failures, in the order of FeedFailure
     * @param bool              $ongoing  whether no day ended it yet
     */
    public function __construct(
        public \DateTimeImmutable $first,
        public \DateTimeImmutable $last,
        public array $failures,
        public bool $ongoing,
    ) {}

    /**
     * An outage goes on while the last reading of the feed failed and no day ended it: its last day is today, or
     * yesterday while today has no reading yet. The rows of a day do not say which reading came last: a failure at
     * 3:00 then readings that succeed leave a failed day, but the outage is over.
     *
     * @param non-empty-array<string, list<FeedFailure>> $days    the kinds of the failures of each day with a reading,
     *                                                           by day "2026-12-07", in order
     * @param string                                     $today   "2026-12-07"
     * @param bool                                       $failing whether the last reading of the feed failed
     *
     * @return list<self> from the oldest
     */
    public static function all(array $days, string $today, bool $failing): array
    {
        $yesterday = self::day($today)->modify('-1 day')->format('Y-m-d');
        $runs = [];
        $run = null;
        foreach ($days as $day => $failures) {
            $follows = null !== $run && self::day($run['last'])->modify('+1 day')->format('Y-m-d') === $day;
            if ([] === $failures || !$follows) {
                $runs[] = $run;
                $run = null;
            }

            if ([] !== $failures) {
                $run = [
                    'first' => $run['first'] ?? $day,
                    'last' => $day,
                    'failures' => [...($run['failures'] ?? []), ...$failures],
                ];
            }
        }

        $runs[] = $run;

        return array_values(array_map(
            static fn(array $run): self => new self(
                self::day($run['first']),
                self::day($run['last']),
                array_values(array_filter(FeedFailure::cases(), static fn(FeedFailure $failure): bool => \in_array(
                    $failure,
                    $run['failures'],
                    strict: true,
                ))),
                $failing
                && ($run['last'] === $today || $run['last'] === $yesterday && !\array_key_exists($today, $days)),
            ),
            array_filter($runs),
        ));
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
