<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202235052 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the unread and the read articles of each account, and the number of entries of the last reading of each feed';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE read_article (read_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, read_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_BEDD6CEA9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BEDD6CEA7294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'CREATE INDEX idx_read_article_account_read ON read_article (account_id, read_at, published_at, article_id)',
        );
        $this->addSql('CREATE INDEX idx_read_article_feed ON read_article (feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_read_article_account_article ON read_article (account_id, article_id)');
        $this->addSql('CREATE INDEX IDX_BEDD6CEA9B6B5FBA ON read_article (account_id)');
        $this->addSql('CREATE INDEX IDX_BEDD6CEA7294869C ON read_article (article_id)');
        $this->addSql(
            'CREATE TABLE unread_article (unread_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_8E6AD8849B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_8E6AD8847294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'CREATE INDEX idx_unread_article_account_published ON unread_article (account_id, published_at, article_id)',
        );
        $this->addSql('CREATE INDEX idx_unread_article_account_feed ON unread_article (account_id, feed_id)');
        $this->addSql('CREATE INDEX idx_unread_article_feed ON unread_article (feed_id)');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_unread_article_account_article ON unread_article (account_id, article_id)',
        );
        $this->addSql('CREATE INDEX IDX_8E6AD8849B6B5FBA ON unread_article (account_id)');
        $this->addSql('CREATE INDEX IDX_8E6AD8847294869C ON unread_article (article_id)');
        $this->addSql('ALTER TABLE feed ADD COLUMN entry_count SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE read_article');
        $this->addSql('DROP TABLE unread_article');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__feed AS SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures, was_private FROM feed',
        );
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, requested_at DATETIME DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL, was_private BOOLEAN DEFAULT 0 NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO feed (feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures, was_private) SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures, was_private FROM __temp__feed',
        );
        $this->addSql('DROP TABLE __temp__feed');
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
    }
}
