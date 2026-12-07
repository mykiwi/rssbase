<?php

declare(strict_types=1);

namespace App\Migrations;

use App\Feed\Statistics\StatisticsRebuild;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207141609 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Count the articles of each feed by day and by section of their addresses, for the statistics of the feed';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE feed_day (feed_day_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, day DATE NOT NULL, article_count INTEGER NOT NULL)',
        );
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_day ON feed_day (feed_id, day)');
        $this->addSql(
            'CREATE TABLE feed_section (feed_section_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, site VARCHAR(253) NOT NULL, path VARCHAR(2048) NOT NULL, article_count INTEGER NOT NULL, first_published_at DATETIME NOT NULL)',
        );
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_section ON feed_section (feed_id, site, path)');
    }

    /**
     * After up(), whose statements run once it returns, and in the same transaction.
     */
    public function postUp(Schema $schema): void
    {
        // A dry run (--dry-run, --write-sql) calls postUp() without creating the tables.
        if (!$this->connection->createSchemaManager()->tablesExist(['feed_section'])) {
            return;
        }

        StatisticsRebuild::run($this->connection);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE feed_day');
        $this->addSql('DROP TABLE feed_section');
    }
}
