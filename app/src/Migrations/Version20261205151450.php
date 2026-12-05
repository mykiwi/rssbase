<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261205151450 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the articles of "Favorites" and "Read later" in RssBase, a prototype until the lexicon of the library holds them';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE shelved_article (shelved_article_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, shelf VARCHAR(16) NOT NULL, feed_id INTEGER NOT NULL, published_at DATETIME NOT NULL, shelved_at DATETIME NOT NULL, account_id INTEGER NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_7274DDB79B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_7274DDB77294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'CREATE INDEX idx_shelved_article_account_shelf_published ON shelved_article (account_id, shelf, published_at, article_id)',
        );
        $this->addSql('CREATE INDEX idx_shelved_article_article ON shelved_article (article_id)');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_shelved_article_account_shelf_article ON shelved_article (account_id, shelf, article_id)',
        );
        $this->addSql('CREATE INDEX IDX_7274DDB79B6B5FBA ON shelved_article (account_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE shelved_article');
    }
}
