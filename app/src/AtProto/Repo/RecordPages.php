<?php

declare(strict_types=1);

namespace App\AtProto\Repo;

use App\AtProto\Deadline;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\JsonObject;
use Psr\Clock\ClockInterface;

/**
 * A listing of records, in the repository or in a space, read page by page through its cursors. The PDS is the server
 * that an account names, and "Subscriptions" reads its lists at each render: the pages of a listing take 20 seconds at
 * most, and 100 pages, as a PDS could give cursors without end.
 */
final readonly class RecordPages
{
    /**
     * The most that listRecords returns at once.
     */
    public const int PAGE_SIZE = 100;

    private const int MAX_PAGES = 100;

    private const float MAX_DURATION = 20.0;

    public function __construct(
        private ClockInterface $clock,
    ) {}

    /**
     * @param string                                $listing what the PDS lists, for the error
     * @param \Closure(?string, float): ?JsonObject $page    the page after this cursor, within these seconds, or null when
     *                                                       there is nothing to list
     * @param \Closure(JsonObject): ?Record         $record  the record of a listed object, or null when the lexicon does
     *                                                       not allow it
     *
     * @return list<Record>
     *
     * @throws ProviderUnreachable
     */
    public function read(string $listing, \Closure $page, \Closure $record): array
    {
        $records = [];
        $cursor = null;
        $pages = 0;
        $deadline = Deadline::in(self::MAX_DURATION, $this->clock);

        do {
            $left = $deadline->left();
            if ($left <= 0) {
                throw new ProviderUnreachable(\sprintf('%s took more than %d seconds.', $listing, self::MAX_DURATION));
            }

            $answer = $page($cursor, $left);
            $listed = $answer?->objects('records') ?? [];
            foreach ($listed as $object) {
                $found = $record($object);
                if (null !== $found) {
                    $records[] = $found;
                }
            }

            $cursor = $answer?->string('cursor');
        } while (null !== $cursor && [] !== $listed && ++$pages < self::MAX_PAGES);

        return $records;
    }
}
