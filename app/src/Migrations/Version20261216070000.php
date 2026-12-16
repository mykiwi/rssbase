<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the feeds that the page of an article relayed by an aggregator announces, for its button "Subscribe"';
    }

    /**
     * Written by hand: the diff copies the table, which loses the partial index of the target (App\Entity\Article). The
     * worker fills the column after the next readings of the feeds in the category "aggregator".
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article ADD COLUMN announced_feeds CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article DROP COLUMN announced_feeds');
    }
}
