<?php

declare(strict_types=1);

namespace Neos\Flow\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The addresses that led nowhere
 */
final class Version20261231000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the table of Kiltau.NotFoundMonitor';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed on MySQL or MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE kiltau_notfound_request (
                hash CHAR(64) NOT NULL,
                host VARCHAR(255) NOT NULL,
                path VARCHAR(500) NOT NULL,
                hits INT UNSIGNED NOT NULL,
                first_seen DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                last_seen DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                referrer VARCHAR(500) NOT NULL,
                status VARCHAR(16) NOT NULL,
                INDEX status_hits (status, hits),
                INDEX last_seen (last_seen),
                PRIMARY KEY (hash)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_bin` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed on MySQL or MariaDB.');

        $this->addSql('DROP TABLE kiltau_notfound_request');
    }
}
