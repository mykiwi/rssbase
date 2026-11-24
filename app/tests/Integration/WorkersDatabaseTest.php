<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Messenger\Worker;
use Zenstruck\Messenger\Monitor\Stamp\MonitorStamp;

/**
 * The queue of Messenger and the history of its workers live in their own database, apart from the tables of the
 * application. The tests run Messenger with "sync://": this test builds the transport of production from its DSN.
 */
final class WorkersDatabaseTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        self::connection('workers')->executeStatement('DELETE FROM messenger_messages');
        self::connection('workers')->executeStatement('DELETE FROM processed_messages');
    }

    public function testAWorkerTakesItsMessagesAndKeepsItsHistoryInTheDatabaseOfTheWorkers(): void
    {
        $transport = self::transportOfProduction();
        // A message without a handler: the worker records its failure.
        $transport->send(new Envelope(new \stdClass(), [new MonitorStamp()]));
        static::assertSame(1, self::rows('messenger_messages'));

        self::consumeOneMessage($transport);

        static::assertSame(0, self::rows('messenger_messages'));
        static::assertSame(
            [\stdClass::class],
            self::connection('workers')->fetchFirstColumn('SELECT message_type FROM processed_messages'),
        );
        static::assertFalse(self::connection('default')->createSchemaManager()->tablesExist(['messenger_messages']));
        static::assertFalse(self::connection('default')->createSchemaManager()->tablesExist(['processed_messages']));
    }

    private static function transportOfProduction(): TransportInterface
    {
        $factory = self::getContainer()->get('messenger.transport_factory');
        $serializer = self::getContainer()->get('messenger.default_serializer');
        static::assertInstanceOf(TransportFactoryInterface::class, $factory);
        static::assertInstanceOf(SerializerInterface::class, $serializer);
        $dsn = $_ENV['MESSENGER_TRANSPORT_DSN'] ?? null;
        static::assertIsString($dsn);

        return $factory->createTransport($dsn, ['transport_name' => 'async'], $serializer);
    }

    private static function consumeOneMessage(TransportInterface $transport): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        $bus = self::getContainer()->get(MessageBusInterface::class);
        static::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        static::assertInstanceOf(MessageBusInterface::class, $bus);
        $limit = new StopWorkerOnMessageLimitListener(1);
        $dispatcher->addSubscriber($limit);

        try {
            new Worker(['async' => $transport], $bus, $dispatcher)->run(['sleep' => 0]);
        } finally {
            $dispatcher->removeSubscriber($limit);
        }
    }

    private static function rows(string $table): int
    {
        return (int) self::connection('workers')->fetchOne("SELECT COUNT(*) FROM {$table}");
    }

    private static function connection(string $name): Connection
    {
        $doctrine = self::getContainer()->get('doctrine');
        static::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $connection = $doctrine->getConnection($name);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
