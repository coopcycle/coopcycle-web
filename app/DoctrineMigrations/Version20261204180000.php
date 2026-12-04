<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Deliveries other coops ask us to do. The delivery is only created once
 * the request is accepted.
 *
 * @see docs/subcontracting.md
 */
final class Version20261204180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add subcontract_request';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE subcontract_request (id SERIAL NOT NULL, delivery_id INT DEFAULT NULL, contractor_id INT NOT NULL, remote_id VARCHAR(255) NOT NULL, state VARCHAR(32) NOT NULL, payload JSON NOT NULL, price INT DEFAULT NULL, chain JSON NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, rejection_reason VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_54A6659412136921 ON subcontract_request (delivery_id)');
        $this->addSql('CREATE INDEX IDX_54A66594B0265DC7 ON subcontract_request (contractor_id)');
        $this->addSql('CREATE UNIQUE INDEX subcontract_request_contractor_remote_id_unique ON subcontract_request (contractor_id, remote_id)');
        $this->addSql('ALTER TABLE subcontract_request ADD CONSTRAINT FK_54A6659412136921 FOREIGN KEY (delivery_id) REFERENCES delivery (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontract_request ADD CONSTRAINT FK_54A66594B0265DC7 FOREIGN KEY (contractor_id) REFERENCES contractor (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE subcontract_request');
    }
}
