<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207103756 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the old addresses of the feeds whose address an account changed, with their articles';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE moved_feed (moved_feed_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, moved_at DATETIME NOT NULL, orphaned_at DATETIME DEFAULT NULL, account_id INTEGER NOT NULL, from_feed_id INTEGER NOT NULL, to_feed_id INTEGER NOT NULL, CONSTRAINT FK_DCDADC779B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_DCDADC77D7FB5FAC FOREIGN KEY (from_feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_DCDADC77DF3D81F6 FOREIGN KEY (to_feed_id) REFERENCES feed (feed_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_moved_feed_account_to ON moved_feed (account_id, to_feed_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_moved_feed_account_from ON moved_feed (account_id, from_feed_id)');
        $this->addSql('CREATE INDEX IDX_DCDADC779B6B5FBA ON moved_feed (account_id)');
        $this->addSql('CREATE INDEX IDX_DCDADC77D7FB5FAC ON moved_feed (from_feed_id)');
        $this->addSql('CREATE INDEX IDX_DCDADC77DF3D81F6 ON moved_feed (to_feed_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE moved_feed');
    }
}
