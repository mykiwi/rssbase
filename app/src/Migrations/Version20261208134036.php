<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208134036 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the analysis of each article by a language model, and whether the analysis of each feed is on';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE article_analysis (article_analysis_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, kind VARCHAR(16) NOT NULL, clickbait BOOLEAN NOT NULL, suggested_title VARCHAR(512) DEFAULT NULL, question BOOLEAN NOT NULL, short_answer VARCHAR(1024) DEFAULT NULL, model VARCHAR(128) NOT NULL, prompt_version SMALLINT NOT NULL, analyzed_at DATETIME NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_55DB335B7294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_article_analysis_feed ON article_analysis (feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_article_analysis_article ON article_analysis (article_id)');
        $this->addSql('ALTER TABLE feed ADD COLUMN analysis_enabled BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE article_analysis');
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__feed AS SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count FROM feed',
        );
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, requested_at DATETIME DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, failure_cause VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL, was_private BOOLEAN DEFAULT 0 NOT NULL, entry_count SMALLINT DEFAULT NULL)',
        );
        $this->addSql(
            'INSERT INTO feed (feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count) SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count FROM __temp__feed',
        );
        $this->addSql('DROP TABLE __temp__feed');
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
    }
}
