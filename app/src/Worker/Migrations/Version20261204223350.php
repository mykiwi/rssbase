<?php

declare(strict_types=1);

namespace App\Worker\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204223350 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add to the history of the workers the identities of each message and its input (messenger-monitor-bundle 0.8)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__processed_messages AS SELECT run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id FROM processed_messages',
        );
        $this->addSql('DROP TABLE processed_messages');
        $this->addSql(
            'CREATE TABLE processed_messages (run_id INTEGER NOT NULL, attempt SMALLINT NOT NULL, message_type VARCHAR(255) NOT NULL, description CLOB DEFAULT NULL, dispatched_at DATETIME NOT NULL, received_at DATETIME NOT NULL, finished_at DATETIME NOT NULL, wait_time BIGINT NOT NULL, handle_time BIGINT NOT NULL, memory_usage BIGINT NOT NULL, transport VARCHAR(255) NOT NULL, tags VARCHAR(255) DEFAULT NULL, failure_type VARCHAR(255) DEFAULT NULL, failure_message CLOB DEFAULT NULL, results CLOB DEFAULT NULL, id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, message_id VARCHAR(255) DEFAULT NULL, correlation_id VARCHAR(255) DEFAULT NULL, causation_id VARCHAR(255) DEFAULT NULL, input CLOB DEFAULT NULL)',
        );
        $this->addSql(
            'INSERT INTO processed_messages (run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id) SELECT run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id FROM __temp__processed_messages',
        );
        $this->addSql('DROP TABLE __temp__processed_messages');
        $this->addSql('CREATE INDEX IDX_4CC3B3B4537A1329 ON processed_messages (message_id)');
        $this->addSql('CREATE INDEX IDX_4CC3B3B49924E382 ON processed_messages (correlation_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TEMPORARY TABLE __temp__processed_messages AS SELECT run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id FROM processed_messages',
        );
        $this->addSql('DROP TABLE processed_messages');
        $this->addSql(
            'CREATE TABLE processed_messages (run_id INTEGER NOT NULL, attempt SMALLINT NOT NULL, message_type VARCHAR(255) NOT NULL, description CLOB DEFAULT NULL, dispatched_at DATETIME NOT NULL, received_at DATETIME NOT NULL, finished_at DATETIME NOT NULL, wait_time BIGINT NOT NULL, handle_time BIGINT NOT NULL, memory_usage BIGINT NOT NULL, transport VARCHAR(255) NOT NULL, tags VARCHAR(255) DEFAULT NULL, failure_type VARCHAR(255) DEFAULT NULL, failure_message CLOB DEFAULT NULL, results CLOB DEFAULT NULL, id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL)',
        );
        $this->addSql(
            'INSERT INTO processed_messages (run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id) SELECT run_id, attempt, message_type, description, dispatched_at, received_at, finished_at, wait_time, handle_time, memory_usage, transport, tags, failure_type, failure_message, results, id FROM __temp__processed_messages',
        );
        $this->addSql('DROP TABLE __temp__processed_messages');
    }
}
