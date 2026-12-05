<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\ReadArticleRepository;
use App\Repository\ShelvedArticleRepository;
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
        private ShelvedArticleRepository $shelved,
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
     * The check of a line: the article becomes read if it was unread, and leaves "Read later", which keeps an article
     * until the reader checks it.
     */
    public function check(Did $did, Uuid $id): MarkedPage
    {
        return $this->connection->transactional(fn(): MarkedPage => MarkedPage::of(
            $this->markRead($did, [$id]),
            later: $this->shelved->remove($did, [$id], Shelf::Later),
        ));
    }

    /**
     * "Undo" of a page or of a check: its articles become unread again, and go back to "Read later".
     */
    public function restore(Did $did, MarkedPage $marked): void
    {
        $this->connection->transactional(function () use ($did, $marked): void {
            $this->markUnread($did, $marked->ids());
            $this->shelved->add($did, $marked->laterIds(), Shelf::Later, $this->clock->now());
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
