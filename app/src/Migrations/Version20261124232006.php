<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124232006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the feeds, their articles and the index of the feeds of each account, and date the last visit of an account';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE account_feed (account_feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(512) DEFAULT NULL, account_id INTEGER NOT NULL, feed_id INTEGER NOT NULL, CONSTRAINT FK_AFD3C3019B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_AFD3C30151A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_account_feed_feed ON account_feed (feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_feed ON account_feed (account_id, feed_id)');
        $this->addSql('CREATE INDEX IDX_AFD3C3019B6B5FBA ON account_feed (account_id)');
        $this->addSql(
            'CREATE TABLE article (article_id BLOB NOT NULL, identity BLOB NOT NULL, url VARCHAR(2048) DEFAULT NULL, title VARCHAR(512) NOT NULL, author VARCHAR(255) DEFAULT NULL, published_at DATETIME NOT NULL, first_seen_at DATETIME NOT NULL, reading_minutes SMALLINT DEFAULT NULL, body_hash BLOB DEFAULT NULL, full_state VARCHAR(10) DEFAULT NULL, full_requested_at DATETIME DEFAULT NULL, feed_id INTEGER NOT NULL, PRIMARY KEY (article_id), CONSTRAINT FK_23A0E6651A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_article_feed_published ON article (feed_id, published_at, article_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_article_feed_identity ON article (feed_id, identity)');
        $this->addSql('CREATE INDEX IDX_23A0E6651A5BC03 ON article (feed_id)');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, failure VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL)',
        );
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
        $this->addSql('ALTER TABLE account ADD COLUMN last_seen_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE account_feed');
        $this->addSql('DROP TABLE article');
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__account AS SELECT account_id, did, handle, last_login_at FROM account',
        );
        $this->addSql('DROP TABLE account');
        $this->addSql(
            'CREATE TABLE account (account_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, did VARCHAR(2048) NOT NULL, handle VARCHAR(253) NOT NULL, last_login_at DATETIME NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO account (account_id, did, handle, last_login_at) SELECT account_id, did, handle, last_login_at FROM __temp__account',
        );
        $this->addSql('DROP TABLE __temp__account');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_did ON account (did)');
    }
}
