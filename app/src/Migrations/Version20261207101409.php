<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207101409 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the chosen title and the categories of the private subscriptions that RssBase keeps';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE private_subscription ADD COLUMN custom_title VARCHAR(512) DEFAULT NULL');
        $this->addSql('ALTER TABLE private_subscription ADD COLUMN tags CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__private_subscription AS SELECT private_subscription_id, record_key, feed_url, site_url, title, created_at, account_id FROM private_subscription',
        );
        $this->addSql('DROP TABLE private_subscription');
        $this->addSql(
            'CREATE TABLE private_subscription (private_subscription_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, record_key VARCHAR(52) NOT NULL, feed_url VARCHAR(2048) NOT NULL, site_url VARCHAR(2048) DEFAULT NULL, title VARCHAR(512) DEFAULT NULL, created_at VARCHAR(40) NOT NULL, account_id INTEGER NOT NULL, CONSTRAINT FK_F5BBCCD19B6B5FBA FOREIGN KEY (account_id) REFERENCES account (account_id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)',
        );
        $this->addSql(
            'INSERT INTO private_subscription (private_subscription_id, record_key, feed_url, site_url, title, created_at, account_id) SELECT private_subscription_id, record_key, feed_url, site_url, title, created_at, account_id FROM __temp__private_subscription',
        );
        $this->addSql('DROP TABLE __temp__private_subscription');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_private_subscription_account_key ON private_subscription (account_id, record_key)',
        );
        $this->addSql('CREATE INDEX IDX_F5BBCCD19B6B5FBA ON private_subscription (account_id)');
    }
}
