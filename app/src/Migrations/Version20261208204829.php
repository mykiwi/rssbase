<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208204829 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep each call to a language model about an article: its request, its answer, its error and its duration';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE language_model_call (language_model_call_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, feed_id INTEGER NOT NULL, origin VARCHAR(16) NOT NULL, attempt SMALLINT NOT NULL, model VARCHAR(128) NOT NULL, prompt_version SMALLINT NOT NULL, request CLOB NOT NULL, status SMALLINT DEFAULT NULL, response CLOB DEFAULT NULL, error CLOB DEFAULT NULL, duration_ms INTEGER NOT NULL, called_at DATETIME NOT NULL, article_id BLOB NOT NULL, CONSTRAINT FK_A1C068C47294869C FOREIGN KEY (article_id) REFERENCES article (article_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql('CREATE INDEX idx_language_model_call_feed ON language_model_call (feed_id)');
        $this->addSql('CREATE INDEX IDX_A1C068C47294869C ON language_model_call (article_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE language_model_call');
    }
}
