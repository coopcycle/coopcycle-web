<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A delivery form configured with a store now inherits the store's pricing,
 * time slot, package set and weight settings, unless told to override them.
 *
 * Every existing form is migrated as overriding everything, so that it keeps
 * running with its own settings, whether or not it has a store. New forms
 * inherit everything by default.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/5432
 */
final class Version20261208122221 extends AbstractMigration
{
    private const COLUMNS = [
        'override_pricing_rule_set',
        'override_time_slot',
        'override_package_set',
        'override_with_weight',
    ];

    public function getDescription(): string
    {
        return 'Add DeliveryForm override flags, set on every existing form';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $column) {
            // The default fills in existing rows, then goes away: the entity
            // decides the value for new rows.
            $this->addSql(sprintf('ALTER TABLE delivery_form ADD %s BOOLEAN DEFAULT TRUE NOT NULL', $column));
            $this->addSql(sprintf('ALTER TABLE delivery_form ALTER %s DROP DEFAULT', $column));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as $column) {
            $this->addSql(sprintf('ALTER TABLE delivery_form DROP %s', $column));
        }
    }
}
