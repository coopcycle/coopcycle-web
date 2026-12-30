<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give a gift card purchase its own secret, so a sequential id is no longer proof of purchase.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE gift_card ADD purchase_token VARCHAR(64) DEFAULT NULL');
        // Postgres lets NULLs repeat in a unique index, which is what cards
        // granted by an admin need: they were never bought, so they have no
        // token and no confirmation page.
        $this->addSql('CREATE UNIQUE INDEX uniq_gift_card_purchase_token ON gift_card (purchase_token)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_gift_card_purchase_token');
        $this->addSql('ALTER TABLE gift_card DROP purchase_token');
    }
}
