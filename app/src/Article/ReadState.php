<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\ReadArticleRepository;
use App\Repository\UnreadArticleRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What the reader does with the read state of an account: each action moves the rows between the unread and the read
 * articles in one transaction. An action repeated changes nothing.
 */
final readonly class ReadState
{
    public function __construct(
        private UnreadArticleRepository $unread,
        private ReadArticleRepository $read,
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    /**
     * The unread articles among these become read, all at the same date. Another article, read, older than the
     * subscription or of another account, does not change.
     *
     * @param list<Uuid> $ids the articles that a page showed
     *
     * @return list<Uuid> the articles that became read, which "Undo" makes unread again
     */
    public function markRead(Did $did, array $ids): array
    {
        return $this->connection->transactional(function () use ($did, $ids): array {
            $moved = $this->read->addUnread($did, $ids, $this->clock->now());
            $this->unread->remove($did, $moved);

            return $moved;
        });
    }

    /**
     * The read articles among these become unread again.
     *
     * @param list<Uuid> $ids
     */
    public function markUnread(Did $did, array $ids): void
    {
        $this->connection->transactional(function () use ($did, $ids): void {
            $this->read->remove($did, $this->unread->addRead($did, $ids));
        });
    }

    /**
     * The reader opened the article: it becomes read, unread or older than the subscription as it was. An article read
     * before keeps its date, and the history keeps its order.
     */
    public function open(Did $did, Uuid $id): void
    {
        $this->connection->transactional(function () use ($did, $id): void {
            $this->read->addOpened($did, $id, $this->clock->now());
            $this->unread->remove($did, [$id]);
        });
    }
}
