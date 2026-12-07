<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207101929 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index the categories of the feeds that each account follows';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE account_feed_category (account_feed_category_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(640) NOT NULL, folded VARCHAR(640) NOT NULL, account_id INTEGER NOT NULL, feed_id INTEGER NOT NULL, CONSTRAINT FK_B9BFB2D59B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B9BFB2D551A5BC03 FOREIGN KEY (feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'CREATE INDEX idx_account_feed_category_account_folded ON account_feed_category (account_id, folded, feed_id)',
        );
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_account_feed_category ON account_feed_category (account_id, feed_id, folded)',
        );
        $this->addSql('CREATE INDEX IDX_B9BFB2D59B6B5FBA ON account_feed_category (account_id)');
        $this->addSql('CREATE INDEX IDX_B9BFB2D551A5BC03 ON account_feed_category (feed_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE account_feed_category');
    }
}
