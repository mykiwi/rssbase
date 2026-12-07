<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207110218 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the folders of the file of an import, which its page proposes as categories';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE opml_import_folder (opml_import_folder_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, folder VARCHAR(512) NOT NULL, feed_key VARCHAR(52) NOT NULL, opml_import_id INTEGER NOT NULL, CONSTRAINT FK_CBA3C4E34581FD37 FOREIGN KEY (opml_import_id) REFERENCES opml_import (opml_import_id) NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_opml_import_folder_import ON opml_import_folder (opml_import_id, folder)');
        $this->addSql('CREATE INDEX IDX_CBA3C4E34581FD37 ON opml_import_folder (opml_import_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE opml_import_folder');
    }
}
