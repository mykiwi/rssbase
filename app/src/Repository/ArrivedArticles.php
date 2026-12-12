<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

/**
 * The articles that arrive while a list of articles shows. SQLite gives each new row of article a rowid greater than
 * all the others: the articles of a list are those up to the last rowid when it showed. A row of account_article keeps
 * the rowid of the copy that created it (its arrival), so that it stays in the list when another copy shows it. A row
 * that "Undo" or a new subscription makes unread points to an article seen before, which the list shows. The rowid of
 * the last article can come back only when that article is erased with its feed (FeedRepository), and VACUUM, which
 * would number the rows again, does not run.
 */
final readonly class ArrivedArticles
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function last(): int
    {
        return (int) $this->connection->fetchOne('SELECT COALESCE(MAX(rowid), 0) FROM article');
    }
}
