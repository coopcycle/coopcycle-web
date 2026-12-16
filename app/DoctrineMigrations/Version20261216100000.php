<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The deliveries we hand to a subcontractor coop, and the link from each task
 * to the hand-over it is part of while that one is not final.
 *
 * @see docs/subcontracting.md
 */
final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add subcontract and task.subcontract_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE subcontract (id UUID NOT NULL, subcontractor_id INT NOT NULL, delivery_id INT NOT NULL, state VARCHAR(32) NOT NULL, remote_id INT DEFAULT NULL, price INT DEFAULT NULL, chain JSON NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, responded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, rejection_reason VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E21F95D0FD2F7858 ON subcontract (subcontractor_id)');
        $this->addSql('CREATE INDEX IDX_E21F95D012136921 ON subcontract (delivery_id)');
        $this->addSql('CREATE TABLE subcontract_task (subcontract_id UUID NOT NULL, task_id INT NOT NULL, PRIMARY KEY(subcontract_id, task_id))');
        $this->addSql('CREATE INDEX IDX_7702B0D26AF68348 ON subcontract_task (subcontract_id)');
        $this->addSql('CREATE INDEX IDX_7702B0D28DB60186 ON subcontract_task (task_id)');
        $this->addSql('ALTER TABLE subcontract ADD CONSTRAINT FK_E21F95D0FD2F7858 FOREIGN KEY (subcontractor_id) REFERENCES subcontractor (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontract ADD CONSTRAINT FK_E21F95D012136921 FOREIGN KEY (delivery_id) REFERENCES delivery (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontract_task ADD CONSTRAINT FK_7702B0D26AF68348 FOREIGN KEY (subcontract_id) REFERENCES subcontract (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontract_task ADD CONSTRAINT FK_7702B0D28DB60186 FOREIGN KEY (task_id) REFERENCES task (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE task ADD subcontract_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE task ADD CONSTRAINT FK_527EDB256AF68348 FOREIGN KEY (subcontract_id) REFERENCES subcontract (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_527EDB256AF68348 ON task (subcontract_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task DROP CONSTRAINT FK_527EDB256AF68348');
        $this->addSql('DROP INDEX IDX_527EDB256AF68348');
        $this->addSql('ALTER TABLE task DROP subcontract_id');
        $this->addSql('DROP TABLE subcontract_task');
        $this->addSql('DROP TABLE subcontract');
    }
}
