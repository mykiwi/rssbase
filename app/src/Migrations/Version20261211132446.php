<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261211132446 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the article that each entry relays, for the feeds of the category "aggregator", and the version of the rule that found the targets of each feed';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE article ADD COLUMN target_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE feed ADD COLUMN targets_version SMALLINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__article AS SELECT article_id, identity, url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id FROM article',
        );
        $this->addSql('DROP TABLE article');
        $this->addSql(
            'CREATE TABLE article (article_id BLOB NOT NULL, identity BLOB NOT NULL, url VARCHAR(2048) DEFAULT NULL, title VARCHAR(512) NOT NULL, author VARCHAR(255) DEFAULT NULL, published_at DATETIME NOT NULL, first_seen_at DATETIME NOT NULL, reading_minutes SMALLINT DEFAULT NULL, body_hash BLOB DEFAULT NULL, full_state VARCHAR(10) DEFAULT NULL, full_requested_at DATETIME DEFAULT NULL, feed_id INTEGER NOT NULL, PRIMARY KEY (article_id), CONSTRAINT FK_23A0E6651A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'INSERT INTO article (article_id, identity, url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id) SELECT article_id, identity, url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id FROM __temp__article',
        );
        $this->addSql('DROP TABLE __temp__article');
        $this->addSql('CREATE INDEX idx_article_feed_published ON article (feed_id, published_at, article_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_article_feed_identity ON article (feed_id, identity)');
        $this->addSql('CREATE INDEX IDX_23A0E6651A5BC03 ON article (feed_id)');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__feed AS SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled FROM feed',
        );
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, requested_at DATETIME DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, failure_cause VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL, was_private BOOLEAN DEFAULT 0 NOT NULL, entry_count SMALLINT DEFAULT NULL, analysis_enabled BOOLEAN DEFAULT 0 NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO feed (feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled) SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled FROM __temp__feed',
        );
        $this->addSql('DROP TABLE __temp__feed');
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
    }
}
