<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Record which Zelty restaurant a shop is.
 *
 * Zelty broadcasts its webhooks brand-wide, so an event has to be matched to
 * the shop it is about before it is applied. Backfilled for already-connected
 * shops by coopcycle:zelty:backfill-restaurant-ids.
 */
final class Version20261222141320 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add restaurant.zelty_restaurant_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restaurant ADD zelty_restaurant_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restaurant DROP zelty_restaurant_id');
    }
}
