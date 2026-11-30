<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaMailer\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The mail transports (masilia_mail_transport), one per scope. A table that exists is left as it is.
 *
 * @internal
 */
final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create masilia_mail_transport (the mail transport of the default scope and of each site) when it does not exist yet.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This table is created for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_mail_transport (
                id INT AUTO_INCREMENT NOT NULL,
                scope VARCHAR(190) NOT NULL,
                provider VARCHAR(40) NOT NULL,
                variant VARCHAR(20) NOT NULL,
                options LONGTEXT NOT NULL,
                secrets LONGTEXT NOT NULL,
                enabled TINYINT(1) NOT NULL,
                updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                updated_by INT DEFAULT NULL,
                UNIQUE INDEX uniq_masilia_mail_transport_scope (scope),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS masilia_mail_transport');
    }
}
