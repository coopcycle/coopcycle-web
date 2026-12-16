<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The events subcontractor coops send us, kept by id so that one sent twice
 * is applied once.
 *
 * @see docs/subcontracting.md
 */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add subcontract_event';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE subcontract_event (id UUID NOT NULL, subcontract_id UUID NOT NULL, type VARCHAR(32) NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, data JSON NOT NULL, applied_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_185211736AF68348 ON subcontract_event (subcontract_id)');
        $this->addSql('ALTER TABLE subcontract_event ADD CONSTRAINT FK_185211736AF68348 FOREIGN KEY (subcontract_id) REFERENCES subcontract (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE subcontract_event');
    }
}
