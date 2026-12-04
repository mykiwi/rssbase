<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204115705 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mark the subscriptions that an import followed before any reading of their feed succeeded, whose first reading makes no article unread';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE account_feed ADD COLUMN skips_backlog BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__account_feed AS SELECT account_feed_id, title, place, account_id, feed_id FROM account_feed',
        );
        $this->addSql('DROP TABLE account_feed');
        $this->addSql(
            'CREATE TABLE account_feed (account_feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(512) DEFAULT NULL, place VARCHAR(16) DEFAULT \'repository\' NOT NULL, account_id INTEGER NOT NULL, feed_id INTEGER NOT NULL, CONSTRAINT FK_AFD3C3019B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_AFD3C30151A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'INSERT INTO account_feed (account_feed_id, title, place, account_id, feed_id) SELECT account_feed_id, title, place, account_id, feed_id FROM __temp__account_feed',
        );
        $this->addSql('DROP TABLE __temp__account_feed');
        $this->addSql('CREATE INDEX idx_account_feed_feed ON account_feed (feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_feed ON account_feed (account_id, feed_id)');
        $this->addSql('CREATE INDEX IDX_AFD3C3019B6B5FBA ON account_feed (account_id)');
    }
}
