<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207163454 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Count the readings of each feed by day, with their failures by kind, for the history of its readings';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE feed_reading_day (feed_reading_day_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, day DATE NOT NULL, reading_count INTEGER NOT NULL, unreachable_count INTEGER DEFAULT 0 NOT NULL, unreadable_count INTEGER DEFAULT 0 NOT NULL, not_found_count INTEGER DEFAULT 0 NOT NULL)',
        );
        $this->addSql('CREATE UNIQUE INDEX uniq_feed_reading_day ON feed_reading_day (feed_id, day)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE feed_reading_day');
    }
}
