<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214110829 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep when the readings of a feed started to fail, and the new address that a search of its site found';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE feed ADD COLUMN failing_since DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE feed ADD COLUMN suggested_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql('ALTER TABLE feed ADD COLUMN address_searched_at DATETIME DEFAULT NULL');
        // A failing feed fails since its last reading that succeeded, else since the first day of the history of its
        // readings with a failure, else since now: the outages older than 3 days are searched at their next reading.
        $this->addSql(<<<'SQL'
            UPDATE feed SET failing_since = COALESCE(
                last_succeeded_at,
                (
                    SELECT MIN(feed_reading_day.day) || ' 00:00:00' FROM feed_reading_day
                    WHERE feed_reading_day.feed_id = feed.feed_id
                        AND feed_reading_day.unreachable_count + feed_reading_day.unreadable_count
                            + feed_reading_day.not_found_count > 0
                ),
                DATETIME('now')
            )
            WHERE failure IS NOT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__feed AS SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled, targets_version FROM feed',
        );
        $this->addSql('DROP TABLE feed');
        $this->addSql(
            'CREATE TABLE feed (feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, url VARCHAR(2048) NOT NULL, title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, icon_url VARCHAR(2048) DEFAULT NULL, icon_checked_at DATETIME DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, last_modified VARCHAR(255) DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL, last_succeeded_at DATETIME DEFAULT NULL, next_fetch_at DATETIME NOT NULL, requested_at DATETIME DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, failure_cause VARCHAR(16) DEFAULT NULL, failures SMALLINT DEFAULT 0 NOT NULL, was_private BOOLEAN DEFAULT 0 NOT NULL, entry_count SMALLINT DEFAULT NULL, analysis_enabled BOOLEAN DEFAULT 0 NOT NULL, targets_version SMALLINT DEFAULT 0 NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO feed (feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled, targets_version) SELECT feed_id, record_key, url, title, site_url, icon_url, icon_checked_at, etag, last_modified, last_fetched_at, last_succeeded_at, next_fetch_at, requested_at, failure, failure_cause, failures, was_private, entry_count, analysis_enabled, targets_version FROM __temp__feed',
        );
        $this->addSql('DROP TABLE __temp__feed');
        $this->addSql('CREATE INDEX idx_feed_next_fetch_at ON feed (next_fetch_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_record_key ON feed (record_key)');
    }
}
