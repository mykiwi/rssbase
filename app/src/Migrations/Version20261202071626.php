<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202071626 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the private subscriptions of the accounts whose provider serves no spaces, the place of each indexed subscription, and mark the feeds followed in private';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE private_subscription (private_subscription_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, feed_url VARCHAR(2048) NOT NULL, site_url VARCHAR(2048) DEFAULT NULL, title VARCHAR(512) DEFAULT NULL, created_at VARCHAR(40) NOT NULL, account_id INTEGER NOT NULL, CONSTRAINT FK_F5BBCCD19B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_private_subscription_account_key ON private_subscription (account_id, record_key)',
        );
        $this->addSql('CREATE INDEX IDX_F5BBCCD19B6B5FBA ON private_subscription (account_id)');
        $this->addSql('ALTER TABLE account_feed ADD COLUMN place VARCHAR(16) DEFAULT \'repository\' NOT NULL');
        $this->addSql('ALTER TABLE feed ADD COLUMN was_private BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE private_subscription');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__account_feed AS SELECT account_feed_id, title, account_id, feed_id FROM account_feed',
        );
        $this->addSql('DROP TABLE account_feed');
        $this->addSql(
            'CREATE TABLE account_feed (account_feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(512) DEFAULT NULL, account_id INTEGER NOT NULL, feed_id INTEGER NOT NULL, CONSTRAINT FK_AFD3C3019B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_AFD3C30151A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'INSERT INTO account_feed (account_feed_id, title, account_id, feed_id) SELECT account_feed_id, title, account_id, feed_id FROM __temp__account_feed',
        );
        $this->addSql('DROP TABLE __temp__account_feed');
        $this->addSql('CREATE INDEX idx_account_feed_feed ON account_feed (feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_feed ON account_feed (account_id, feed_id)');
        $this->addSql('CREATE INDEX IDX_AFD3C3019B6B5FBA ON account_feed (account_id)');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__feed AS SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures FROM feed',
        );
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, requested_at DATETIME DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO feed (feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures) SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failures FROM __temp__feed',
        );
        $this->addSql('DROP TABLE __temp__feed');
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
    }
}
