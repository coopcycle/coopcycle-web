<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209173032 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schema changes that come with Sylius 2.3';
    }

    public function up(Schema $schema): void
    {
        // Promotions and coupons can now opt out of usage tracking. Sylius
        // defaults both to true, which is the behaviour of 1.14.
        $this->addSql('ALTER TABLE sylius_promotion ADD track_usage BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE sylius_promotion_coupon ADD track_usage BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE sylius_promotion_coupon ADD track_usage_since TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');

        // Sylius 2 moves gateway credentials out of sylius_payment_method into
        // their own table. CoopCycle does not use Sylius payment methods -- the
        // table is created because the entity is mapped, and stays empty.
        $this->addSql('CREATE TABLE sylius_gateway_config (id SERIAL NOT NULL, gateway_name VARCHAR(255) NOT NULL, factory_name VARCHAR(255) NOT NULL, config JSON NOT NULL, PRIMARY KEY(id))');
        $this->addSql('ALTER TABLE sylius_payment_method ADD gateway_config_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_A75B0B0DF23D6140 ON sylius_payment_method (gateway_config_id)');
        $this->addSql('ALTER TABLE sylius_payment_method ADD CONSTRAINT FK_A75B0B0DF23D6140 FOREIGN KEY (gateway_config_id) REFERENCES sylius_gateway_config (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        // The new PaymentRequest feature. Also unused here, but mapped.
        $this->addSql('CREATE TABLE sylius_payment_request (hash UUID NOT NULL, method_id INT NOT NULL, payment_id INT NOT NULL, state VARCHAR(255) NOT NULL, action VARCHAR(255) NOT NULL, payload TEXT NOT NULL, response_data JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(hash))');
        $this->addSql('CREATE INDEX IDX_86D904B19883967 ON sylius_payment_request (method_id)');
        $this->addSql('CREATE INDEX IDX_86D904B4C3A3BB ON sylius_payment_request (payment_id)');
        $this->addSql('ALTER TABLE sylius_payment_request ADD CONSTRAINT FK_86D904B19883967 FOREIGN KEY (method_id) REFERENCES sylius_payment_method (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE sylius_payment_request ADD CONSTRAINT FK_86D904B4C3A3BB FOREIGN KEY (payment_id) REFERENCES sylius_payment (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sylius_payment_request');
        $this->addSql('ALTER TABLE sylius_payment_method DROP CONSTRAINT FK_A75B0B0DF23D6140');
        $this->addSql('DROP INDEX IDX_A75B0B0DF23D6140');
        $this->addSql('ALTER TABLE sylius_payment_method DROP gateway_config_id');
        $this->addSql('DROP TABLE sylius_gateway_config');
        $this->addSql('ALTER TABLE sylius_promotion_coupon DROP track_usage_since');
        $this->addSql('ALTER TABLE sylius_promotion_coupon DROP track_usage');
        $this->addSql('ALTER TABLE sylius_promotion DROP track_usage');
    }
}
