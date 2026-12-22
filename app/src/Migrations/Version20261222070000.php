<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the categories that a language model suggests to an account for a feed';
    }

    /**
     * Written by hand: the diff copies the table, when SQLite adds a nullable column in place.
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account_feed ADD COLUMN category_search_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE account_feed ADD COLUMN suggested_categories CLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE account_feed ADD COLUMN categories_suggested_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account_feed DROP COLUMN categories_suggested_at');
        $this->addSql('ALTER TABLE account_feed DROP COLUMN suggested_categories');
        $this->addSql('ALTER TABLE account_feed DROP COLUMN category_search_at');
    }
}
