<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214183409 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mark the rows of the articles older than the subscription that an account opened or shelved, which it did not receive';
    }

    /**
     * Written by hand, as the partial index (App\Entity\AccountArticle). The rows from before cannot tell an article
     * opened from before the subscription: they count as received.
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account_article ADD COLUMN before_subscription BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('DROP INDEX idx_account_article_read_published');
        $this->addSql(
            'CREATE INDEX idx_account_article_read_published ON account_article (account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL AND before_subscription = 0',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_account_article_read_published');
        $this->addSql(
            'CREATE INDEX idx_account_article_read_published ON account_article (account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL',
        );
        $this->addSql('ALTER TABLE account_article DROP COLUMN before_subscription');
    }
}
