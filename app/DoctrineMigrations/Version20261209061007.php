<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209061007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a type (holiday or sick leave) to holiday requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE holiday_request ADD type VARCHAR(16) DEFAULT \'holiday\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE holiday_request DROP type');
    }
}
