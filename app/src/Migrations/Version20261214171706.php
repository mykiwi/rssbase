<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214171706 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index the read articles by the date of their copy shown, to count the articles received in a period';
    }

    /**
     * Written by hand: DBAL writes no partial index for SQLite, and its diff rebuilds the table without the WHERE of the
     * other indexes (App\Entity\AccountArticle).
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE INDEX idx_account_article_read_published ON account_article (account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_account_article_read_published');
    }
}
