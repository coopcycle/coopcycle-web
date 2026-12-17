<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Default Zelty order push to off for new restaurants.';
    }

    public function up(Schema $schema): void
    {
        // Only the default changes. Restaurants already pushing orders keep
        // their stored value: this must not switch a working shop off.
        $this->addSql('ALTER TABLE restaurant ALTER zelty_orders_enabled SET DEFAULT false');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restaurant ALTER zelty_orders_enabled SET DEFAULT true');
    }
}
