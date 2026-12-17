<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the points (pickup and/or dropoff) a store sends to Cyke.';
    }

    public function up(Schema $schema): void
    {
        // Left NULL on purpose: an empty value means "dropoff only", which is
        // what every store was doing before this setting existed.
        $this->addSql('ALTER TABLE store ADD cyke_task_types TEXT DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN store.cyke_task_types IS '(DC2Type:simple_array)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE store DROP cyke_task_types');
    }
}
