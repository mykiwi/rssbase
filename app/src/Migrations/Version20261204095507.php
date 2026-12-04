<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204095507 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the import of an OPML file by each account, and its feeds until they are written in the account';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE opml_import (opml_import_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, state VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, finished_at DATETIME DEFAULT NULL, invalid_lines INTEGER NOT NULL, followed_public INTEGER NOT NULL, followed_private INTEGER NOT NULL, kept_locally INTEGER NOT NULL, already_followed INTEGER NOT NULL, failing_keys CLOB NOT NULL, account_id INTEGER NOT NULL, CONSTRAINT FK_8D9B736D9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_opml_import_state ON opml_import (state, created_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_opml_import_account ON opml_import (account_id)');
        $this->addSql(
            'CREATE TABLE opml_import_line (opml_import_line_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, position INTEGER NOT NULL, folder VARCHAR(512) DEFAULT NULL, title VARCHAR(512) DEFAULT NULL, address VARCHAR(2048) NOT NULL, choice VARCHAR(8) NOT NULL, state VARCHAR(8) NOT NULL, requested_at DATETIME DEFAULT NULL, feed_key VARCHAR(52) DEFAULT NULL, feed_address VARCHAR(2048) DEFAULT NULL, feed_title VARCHAR(512) DEFAULT NULL, site_url VARCHAR(2048) DEFAULT NULL, failure VARCHAR(16) DEFAULT NULL, opml_import_id INTEGER NOT NULL, CONSTRAINT FK_EB72C9744581FD37 FOREIGN KEY (opml_import_id) REFERENCES opml_import (opml_import_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_opml_import_line_state ON opml_import_line (opml_import_id, state, position)');
        $this->addSql('CREATE INDEX idx_opml_import_line_feed ON opml_import_line (feed_key)');
        $this->addSql('CREATE INDEX IDX_EB72C9744581FD37 ON opml_import_line (opml_import_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE opml_import');
        $this->addSql('DROP TABLE opml_import_line');
    }
}
