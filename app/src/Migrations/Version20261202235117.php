<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The read state starts with every article of the followed feeds unread. An account absent for more than 30 days has
 * no index of its feeds: it finds the most recent articles of its feeds unread when it comes back, as a new subscriber.
 *
 * Until a reading finds its document, a feed counts every article it has as still published, as all start unread: a
 * reading answered 304 keeps the count, so the validators go, and the next reading of each feed counts its entries.
 */
final class Version20261202235117 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make unread every article of the feeds that each account follows';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO unread_article (account_id, article_id, feed_id, published_at)
            SELECT account_feed.account_id, article.article_id, article.feed_id, article.published_at
            FROM account_feed JOIN article ON article.feed_id = account_feed.feed_id
            WHERE true
            ON CONFLICT (account_id, article_id) DO NOTHING
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE feed SET
                entry_count = (SELECT COUNT(*) FROM article WHERE article.feed_id = feed.feed_id),
                etag = NULL,
                last_modified = NULL
            WHERE entry_count IS NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        // The rows that this migration wrote are no longer distinguishable from the later ones: the previous migration
        // drops the table when it goes down. Going up again adds the missing rows only.
    }
}
