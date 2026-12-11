<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\FeedAddress;
use App\Feed\ReadingFailure;
use App\Feed\Refresh\Reading;
use App\Feed\Refresh\ReadingResult;
use App\Repository\FeedRepository;
use Psr\Clock\ClockInterface;

/**
 * The feed of an imported line, as its opening left it, before it enters the index of the account. A feed that a
 * reading reached in the last minutes keeps what that reading found: another reader follows it.
 */
final readonly class FirstReading
{
    public function __construct(
        private FeedRepository $feeds,
        private ReadingResult $result,
        private ClockInterface $clock,
    ) {}

    public function apply(FeedAddress $address, ImportChoice $choice, Reading|ReadingFailure $reading): void
    {
        $now = $this->clock->now();
        $this->feeds->addMissing([$address], $now);
        if (ImportChoice::Private === $choice) {
            $this->feeds->markPrivate([$address->recordKey()]);
        }

        $feed = $this->feeds->findOneByKey($address->recordKey());
        if (null !== $feed && !$feed->wasReadRecently($now)) {
            $this->result->apply($feed, $reading, $now);
            $this->result->catchUp($feed);
            $this->feeds->save($feed);
        }
    }
}
