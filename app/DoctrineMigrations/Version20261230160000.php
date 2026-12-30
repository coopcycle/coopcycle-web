<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let a Mercado Pago payment pay for one order only.';
    }

    public function up(Schema $schema): void
    {
        // Pay::handleMercadopagoPayment() checks for an earlier use before
        // accepting a payment id, but that is a read followed by a write: two
        // requests made at the same moment can both find nothing. This is what
        // actually makes the id single-use.
        //
        // Partial, because the vast majority of payments are not Mercado Pago
        // ones and NULL would otherwise be compared row by row.
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_payment_mercadopago_payment_id
            ON sylius_payment ((details->>'mercadopago_payment_id'))
            WHERE details->>'mercadopago_payment_id' IS NOT NULL
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_payment_mercadopago_payment_id');
    }
}
