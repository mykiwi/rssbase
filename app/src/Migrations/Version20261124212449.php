<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124212449 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the key of the account table to account_id, copying its rows';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__account AS SELECT id, did, handle, last_login_at FROM account');
        $this->addSql('DROP TABLE account');
        $this->addSql(
            'CREATE TABLE account (account_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, did VARCHAR(2048) NOT NULL, handle VARCHAR(253) NOT NULL, last_login_at DATETIME NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO account (account_id, did, handle, last_login_at) SELECT id, did, handle, last_login_at FROM __temp__account',
        );
        $this->addSql('DROP TABLE __temp__account');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_did ON account (did)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__account AS SELECT account_id, did, handle, last_login_at FROM account',
        );
        $this->addSql('DROP TABLE account');
        $this->addSql(
            'CREATE TABLE account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, did VARCHAR(2048) NOT NULL, handle VARCHAR(253) NOT NULL, last_login_at DATETIME NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO account (id, did, handle, last_login_at) SELECT account_id, did, handle, last_login_at FROM __temp__account',
        );
        $this->addSql('DROP TABLE __temp__account');
        $this->addSql('CREATE UNIQUE INDEX uniq_account_did ON account (did)');
    }
}
