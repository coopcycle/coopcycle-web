<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A delivery form can now be attached to a store, so that the deliveries it
 * creates land on that store instead of staying standalone.
 *
 * Nullable, so existing forms keep creating standalone deliveries.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/5347
 */
final class Version20261202123556 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add delivery_form.store_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE delivery_form ADD store_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE delivery_form ADD CONSTRAINT FK_831435D5B092A811 FOREIGN KEY (store_id) REFERENCES store (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_831435D5B092A811 ON delivery_form (store_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE delivery_form DROP CONSTRAINT FK_831435D5B092A811');
        $this->addSql('DROP INDEX IDX_831435D5B092A811');
        $this->addSql('ALTER TABLE delivery_form DROP store_id');
    }
}
