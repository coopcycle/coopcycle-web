<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the postal codes of the pickup to the rules sending deliveries to a subcontractor.';
    }

    public function up(Schema $schema): void
    {
        // Empty: the pickup can be anywhere, as before
        $this->addSql("ALTER TABLE subcontractor_rule ADD pickup_postal_codes JSON DEFAULT '[]' NOT NULL");
        $this->addSql('ALTER TABLE subcontractor_rule ALTER pickup_postal_codes DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subcontractor_rule DROP pickup_postal_codes');
    }
}
