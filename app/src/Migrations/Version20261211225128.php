<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Article\ArticleAddress;
use App\Article\LinkedSite;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

final class Version20261211225128 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the keys of the address and of the target of each article, and whether its address leaves the site of its feed, to show the copies of an article as one line';
    }

    /**
     * Three added columns, not the copy of the table that the diff writes once indexes come with them: hundreds of
     * thousands of rows. The keys of every article are computed by the code that a reading runs, in one statement,
     * before the indexes, which then build in one pass. The index of the target is partial, which DBAL cannot write
     * for SQLite.
     */
    public function up(Schema $schema): void
    {
        $this->addKeyFunctions();
        $this->addSql('ALTER TABLE article ADD COLUMN address_key BLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE article ADD COLUMN target_key BLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE article ADD COLUMN leaves_site BOOLEAN DEFAULT 0 NOT NULL');
        // A PHP function returns text: the keys are cast to the BLOB that the application binds, or no key would ever
        // equal one.
        $this->addSql(<<<'SQL'
            UPDATE article SET
                address_key = CAST(key_of_entry(url, article_id) AS BLOB),
                target_key = CAST(key_of_address(target_url) AS BLOB),
                leaves_site = leaves_site_of_feed(
                    url,
                    (SELECT COALESCE(feed.site_url, feed.url) FROM feed WHERE feed.feed_id = article.feed_id)
                )
            SQL);
        $this->addSql('CREATE INDEX idx_article_address_key ON article (address_key)');
        $this->addSql('CREATE INDEX idx_article_target_key ON article (target_key) WHERE target_key IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__article AS SELECT article_id, identity, url, target_url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id FROM article',
        );
        $this->addSql('DROP TABLE article');
        $this->addSql(
            'CREATE TABLE article (article_id BLOB NOT NULL, identity BLOB NOT NULL, url VARCHAR(2048) DEFAULT NULL, target_url VARCHAR(2048) DEFAULT NULL, title VARCHAR(512) NOT NULL, author VARCHAR(255) DEFAULT NULL, published_at DATETIME NOT NULL, first_seen_at DATETIME NOT NULL, reading_minutes SMALLINT DEFAULT NULL, body_hash BLOB DEFAULT NULL, full_state VARCHAR(10) DEFAULT NULL, full_requested_at DATETIME DEFAULT NULL, feed_id INTEGER NOT NULL, PRIMARY KEY (article_id), CONSTRAINT FK_23A0E6651A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'INSERT INTO article (article_id, identity, url, target_url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id) SELECT article_id, identity, url, target_url, title, author, published_at, first_seen_at, reading_minutes, body_hash, full_state, full_requested_at, feed_id FROM __temp__article',
        );
        $this->addSql('DROP TABLE __temp__article');
        $this->addSql('CREATE INDEX idx_article_feed_published ON article (feed_id, published_at, article_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_article_feed_identity ON article (feed_id, identity)');
        $this->addSql('CREATE INDEX IDX_23A0E6651A5BC03 ON article (feed_id)');
    }

    /**
     * The functions of SQLite that the statements of up() call, on the connection that runs them.
     */
    private function addKeyFunctions(): void
    {
        $sqlite = $this->connection->getNativeConnection();
        if (!$sqlite instanceof \Pdo\Sqlite) {
            throw new \LogicException('The keys of the articles are computed by functions of SQLite.');
        }

        $sqlite->createFunction(
            'key_of_entry',
            static fn(?string $url, string $id): string => ArticleAddress::ofEntry($url, Uuid::fromBinary($id)),
            2,
            \Pdo\Sqlite::DETERMINISTIC,
        );
        $sqlite->createFunction('key_of_address', ArticleAddress::keyOf(...), 1, \Pdo\Sqlite::DETERMINISTIC);
        $sqlite->createFunction(
            'leaves_site_of_feed',
            static fn(?string $url, string $site): int => null === LinkedSite::of($url, $site) ? 0 : 1,
            2,
            \Pdo\Sqlite::DETERMINISTIC,
        );
    }
}
