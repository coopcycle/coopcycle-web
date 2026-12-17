<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An assigned task now carries its estimated time of arrival, computed from
 * the courier's task list and the routing engine. It is NULL while the task
 * is unassigned: the time window is shown instead.
 */
final class Version20261204100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add task.eta';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task ADD eta TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task DROP eta');
    }
}
