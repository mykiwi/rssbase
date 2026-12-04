<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Feed\FeedAddress;
use App\Repository\AccountRepository;
use App\Repository\OpmlImportLineRepository;
use App\Repository\OpmlImportRepository;
use App\Subscription\Import\ImportQueue;
use App\Subscription\Import\OpenImportLine;
use App\Subscription\Import\OpmlFeed;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\ResetsTheReading;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The lines of an import that the worker should have opened go again only once the queue of the imports holds no
 * message: a line that waits behind others is not lost.
 */
final class ImportQueueTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private MockClock $clock;

    /** @var list<object> */
    private array $sent = [];

    protected function setUp(): void
    {
        self::resetTheReading();
        $alice = Did::fromString(FakeAtProtoNetwork::ALICE_DID);
        self::service(AccountRepository::class)->recordLogin($alice, Handle::fromString(FakeAtProtoNetwork::ALICE));
        $this->clock = new MockClock('2026-12-04 10:00:00');
        $feeds = array_map(
            static fn(int $feed): OpmlFeed => new OpmlFeed(
                FeedAddress::tryFrom("https://many.fake.test/{$feed}.xml") ?? throw new \LogicException(),
                null,
                null,
            ),
            range(start: 1, end: 3),
        );
        self::service(OpmlImportRepository::class)->review($alice, $feeds, invalid: 0, now: $this->clock->now());
        self::service(OpmlImportRepository::class)->start($alice, $this->clock->now());
        $this->clock->modify('+1 hour');
    }

    public function testNothingGoesAgainWhileTheQueueHoldsMessages(): void
    {
        $transport = new InMemoryTransport();
        $transport->send(new Envelope(new \stdClass()));

        $this->queue($transport)->sendAgain(Did::fromString(FakeAtProtoNetwork::ALICE_DID));

        static::assertSame([], $this->sent);
    }

    public function testTheLinesGoAgainOnceTheQueueIsEmpty(): void
    {
        $this->queue(new InMemoryTransport())->sendAgain(Did::fromString(FakeAtProtoNetwork::ALICE_DID));

        static::assertCount(3, $this->sent);
        static::assertContainsOnlyInstancesOf(OpenImportLine::class, $this->sent);
    }

    private function queue(InMemoryTransport $transport): ImportQueue
    {
        $bus = new class($this->sent) implements MessageBusInterface {
            /**
             * @param list<object> $sent
             */
            public function __construct(
                private array &$sent,
            ) {}

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->sent[] = $message;

                return new Envelope($message);
            }
        };

        return new ImportQueue(
            $bus,
            new NullLogger(),
            self::service(OpmlImportLineRepository::class),
            $this->clock,
            $transport,
        );
    }
}
