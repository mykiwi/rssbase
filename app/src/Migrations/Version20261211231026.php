<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Article\ReadStateConversion;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211231026 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the read state and the shelves of each account by the address of the article, one row for all the copies of an article, instead of one row per article';
    }

    /**
     * The rows of the old tables convert before the indexes, which then build in one pass. Each index but the unique
     * one holds the rows of one list, which DBAL cannot write for SQLite (App\Entity\AccountArticle).
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE account_article (account_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, address_key BLOB NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, other_copies SMALLINT DEFAULT 0 NOT NULL, copy_feeds CLOB DEFAULT NULL, unread BOOLEAN DEFAULT 0 NOT NULL, arrival INTEGER NOT NULL, read_at DATETIME DEFAULT NULL, favorite_at DATETIME DEFAULT NULL, later_at DATETIME DEFAULT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_CB111A2E9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_CB111A2E7294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        foreach (ReadStateConversion::toAddresses() as $statement) {
            $this->addSql($statement);
        }

        $this->addSql(
            'CREATE UNIQUE INDEX uniq_account_article_account_key ON account_article (account_id, address_key)',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_unread ON account_article (account_id, published_at, article_id) WHERE unread = 1',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_unread_feed ON account_article (account_id, feed_id) WHERE unread = 1',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_unread_copies ON account_article (account_id) WHERE unread = 1 AND other_copies > 0',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_read ON account_article (account_id, read_at, published_at, article_id) WHERE read_at IS NOT NULL',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_favorites ON account_article (account_id, published_at, article_id) WHERE favorite_at IS NOT NULL',
        );
        $this->addSql(
            'CREATE INDEX idx_account_article_later ON account_article (account_id, published_at, article_id) WHERE later_at IS NOT NULL',
        );
        $this->addSql('CREATE INDEX idx_account_article_article ON account_article (article_id)');
        $this->addSql('DROP TABLE read_article');
        $this->addSql('DROP TABLE shelved_article');
        $this->addSql('DROP TABLE unread_article');
    }

    /**
     * Each copy of an article in the feeds that the account follows takes the state of its row.
     */
    public function down(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE read_article (read_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, read_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_BEDD6CEA9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BEDD6CEA7294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX IDX_BEDD6CEA7294869C ON read_article (article_id)');
        $this->addSql('CREATE INDEX IDX_BEDD6CEA9B6B5FBA ON read_article (account_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_read_article_account_article ON read_article (account_id, article_id)');
        $this->addSql('CREATE INDEX idx_read_article_feed ON read_article (feed_id)');
        $this->addSql(
            'CREATE INDEX idx_read_article_account_read ON read_article (account_id, read_at, published_at, article_id)',
        );
        $this->addSql(
            'CREATE TABLE shelved_article (shelved_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, shelf VARCHAR(16) NOT NULL COLLATE "BINARY", feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, shelved_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_7274DDB79B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_7274DDB77294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX IDX_7274DDB79B6B5FBA ON shelved_article (account_id)');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_shelved_article_account_shelf_article ON shelved_article (account_id, shelf, article_id)',
        );
        $this->addSql('CREATE INDEX idx_shelved_article_article ON shelved_article (article_id)');
        $this->addSql(
            'CREATE INDEX idx_shelved_article_account_shelf_published ON shelved_article (account_id, shelf, published_at, article_id)',
        );
        $this->addSql(
            'CREATE TABLE unread_article (unread_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_8E6AD8849B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_8E6AD8847294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX IDX_8E6AD8847294869C ON unread_article (article_id)');
        $this->addSql('CREATE INDEX IDX_8E6AD8849B6B5FBA ON unread_article (account_id)');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_unread_article_account_article ON unread_article (account_id, article_id)',
        );
        $this->addSql('CREATE INDEX idx_unread_article_feed ON unread_article (feed_id)');
        $this->addSql('CREATE INDEX idx_unread_article_account_feed ON unread_article (account_id, feed_id)');
        $this->addSql(
            'CREATE INDEX idx_unread_article_account_published ON unread_article (account_id, published_at, article_id)',
        );
        foreach (ReadStateConversion::toArticles() as $statement) {
            $this->addSql($statement);
        }

        $this->addSql('DROP TABLE account_article');
    }
}
