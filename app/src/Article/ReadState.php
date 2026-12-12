<?php

declare(strict_types=1);

namespace App\Article;

use App\AtProto\Identity\Did;
use App\Repository\AccountArticleRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What the reader does with the read state of an account. Each action reaches all the copies of an article at once
 * (App\Repository\ArticleCopy), in one transaction. An action repeated changes nothing.
 */
final readonly class ReadState
{
    public function __construct(
        private AccountArticleRepository $articles,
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
        return $this->articles->markRead($did, $ids, $this->clock->now());
    }

    /**
     * The check of a line: the article becomes read if it was unread, and leaves "Read later", which keeps an article
     * until the reader checks it.
     */
    public function check(Did $did, Uuid $id): MarkedPage
    {
        return $this->connection->transactional(fn(): MarkedPage => MarkedPage::of(
            $this->markRead($did, [$id]),
            later: $this->articles->unshelve($did, [$id], Shelf::Later),
        ));
    }

    /**
     * "Undo" of a page or of a check: its articles become unread again, and go back to "Read later".
     */
    public function restore(Did $did, MarkedPage $marked): void
    {
        $this->connection->transactional(function () use ($did, $marked): void {
            $this->markUnread($did, $marked->ids());
            $this->articles->shelve($did, $marked->laterIds(), Shelf::Later, $this->clock->now());
        });
    }

    /**
     * The read articles among these become unread again.
     *
     * @param list<Uuid> $ids
     */
    public function markUnread(Did $did, array $ids): void
    {
        $this->articles->markUnread($did, $ids);
    }

    /**
     * The reader opened the article: it becomes read, unread or older than the subscription as it was. An article read
     * before keeps its date, and the history keeps its order.
     */
    public function open(Did $did, Uuid $id): void
    {
        $this->articles->open($did, $id, $this->clock->now());
    }
}
