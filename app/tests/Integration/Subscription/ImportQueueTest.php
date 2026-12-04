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
 * An import sends ten lines to the worker at once, and the next one after each line. The lines that the worker should
 * have opened go again only once the queue of the imports holds no message: a line that waits behind others is not
 * lost.
 */
final class ImportQueueTest extends KernelTestCase
{
    use GetsServices;
    use ResetsTheReading;

    private MockClock $clock;

    /** @var list<object> */
    private array $sent = [];

    /** @var list<int> */
    private array $started = [];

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
            range(start: 1, end: 25),
        );
        self::service(OpmlImportRepository::class)->review($alice, $feeds, invalid: 0, now: $this->clock->now());
        $this->started = self::service(OpmlImportRepository::class)
            ->start($alice, $this->clock->now(), first: ImportQueue::IN_FLIGHT);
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

        static::assertSame($this->started, self::linesOf($this->sent));
    }

    public function testAnImportSendsTenLinesAtOnceThenTheNextOneAfterEachLine(): void
    {
        static::assertCount(ImportQueue::IN_FLIGHT, $this->started);

        $this->queue(new InMemoryTransport())->sendNext(Did::fromString(FakeAtProtoNetwork::ALICE_DID));

        static::assertCount(1, $this->sent);
        static::assertNotContains(self::linesOf($this->sent)[0], $this->started);
    }

    /**
     * @param list<object> $messages
     *
     * @return list<int>
     */
    private static function linesOf(array $messages): array
    {
        return array_map(static fn(object $message): int => $message instanceof OpenImportLine
            ? $message->line
            : 0, $messages);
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
