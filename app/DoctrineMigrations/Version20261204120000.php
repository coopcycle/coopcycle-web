<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Configuration for subcontracting deliveries between instances: the coops
 * we send deliveries to (subcontractor) and the coops that send deliveries to
 * us (contractor), with their automatic sending and acceptance rules.
 *
 * @see docs/subcontracting.md
 */
final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add subcontractor, contractor and their rules';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE subcontractor_rule (id SERIAL NOT NULL, subcontractor_id INT NOT NULL, postal_codes JSON NOT NULL, weekdays JSON NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_3096927FD2F7858 ON subcontractor_rule (subcontractor_id)');
        $this->addSql('CREATE TABLE subcontractor_rule_store (rule_id INT NOT NULL, store_id INT NOT NULL, PRIMARY KEY(rule_id, store_id))');
        $this->addSql('CREATE INDEX IDX_84AA658A744E0351 ON subcontractor_rule_store (rule_id)');
        $this->addSql('CREATE INDEX IDX_84AA658AB092A811 ON subcontractor_rule_store (store_id)');
        $this->addSql('CREATE TABLE subcontractor_rule_zone (rule_id INT NOT NULL, zone_id INT NOT NULL, PRIMARY KEY(rule_id, zone_id))');
        $this->addSql('CREATE INDEX IDX_ECFD93CD744E0351 ON subcontractor_rule_zone (rule_id)');
        $this->addSql('CREATE INDEX IDX_ECFD93CD9F2C3FAB ON subcontractor_rule_zone (zone_id)');
        $this->addSql('CREATE TABLE contractor (id SERIAL NOT NULL, store_id INT NOT NULL, base_url VARCHAR(255) NOT NULL, event_secret VARCHAR(255) NOT NULL, closed_weekdays JSON NOT NULL, enabled BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_437BD2EFB092A811 ON contractor (store_id)');
        $this->addSql('CREATE TABLE contractor_closing_rule (contractor_id INT NOT NULL, rule_id INT NOT NULL, PRIMARY KEY(contractor_id, rule_id))');
        $this->addSql('CREATE INDEX IDX_80ADCE37B0265DC7 ON contractor_closing_rule (contractor_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_80ADCE37744E0351 ON contractor_closing_rule (rule_id)');
        $this->addSql('CREATE TABLE subcontractor (id SERIAL NOT NULL, name VARCHAR(255) NOT NULL, base_url VARCHAR(255) NOT NULL, client_id VARCHAR(255) NOT NULL, client_secret VARCHAR(255) NOT NULL, event_secret VARCHAR(255) NOT NULL, price_mode VARCHAR(32) NOT NULL, share_percent INT DEFAULT NULL, accept_timeout INT NOT NULL, enabled BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE contractor_acceptance_rule (id SERIAL NOT NULL, contractor_id INT NOT NULL, postal_codes JSON NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_342619C2B0265DC7 ON contractor_acceptance_rule (contractor_id)');
        $this->addSql('CREATE TABLE contractor_acceptance_rule_zone (rule_id INT NOT NULL, zone_id INT NOT NULL, PRIMARY KEY(rule_id, zone_id))');
        $this->addSql('CREATE INDEX IDX_C4E0DA17744E0351 ON contractor_acceptance_rule_zone (rule_id)');
        $this->addSql('CREATE INDEX IDX_C4E0DA179F2C3FAB ON contractor_acceptance_rule_zone (zone_id)');
        $this->addSql('ALTER TABLE subcontractor_rule ADD CONSTRAINT FK_3096927FD2F7858 FOREIGN KEY (subcontractor_id) REFERENCES subcontractor (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontractor_rule_store ADD CONSTRAINT FK_84AA658A744E0351 FOREIGN KEY (rule_id) REFERENCES subcontractor_rule (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontractor_rule_store ADD CONSTRAINT FK_84AA658AB092A811 FOREIGN KEY (store_id) REFERENCES store (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontractor_rule_zone ADD CONSTRAINT FK_ECFD93CD744E0351 FOREIGN KEY (rule_id) REFERENCES subcontractor_rule (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE subcontractor_rule_zone ADD CONSTRAINT FK_ECFD93CD9F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor ADD CONSTRAINT FK_437BD2EFB092A811 FOREIGN KEY (store_id) REFERENCES store (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor_closing_rule ADD CONSTRAINT FK_80ADCE37B0265DC7 FOREIGN KEY (contractor_id) REFERENCES contractor (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor_closing_rule ADD CONSTRAINT FK_80ADCE37744E0351 FOREIGN KEY (rule_id) REFERENCES closing_rule (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor_acceptance_rule ADD CONSTRAINT FK_342619C2B0265DC7 FOREIGN KEY (contractor_id) REFERENCES contractor (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor_acceptance_rule_zone ADD CONSTRAINT FK_C4E0DA17744E0351 FOREIGN KEY (rule_id) REFERENCES contractor_acceptance_rule (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE contractor_acceptance_rule_zone ADD CONSTRAINT FK_C4E0DA179F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contractor_acceptance_rule_zone');
        $this->addSql('DROP TABLE contractor_acceptance_rule');
        $this->addSql('DROP TABLE contractor_closing_rule');
        $this->addSql('DROP TABLE contractor');
        $this->addSql('DROP TABLE subcontractor_rule_zone');
        $this->addSql('DROP TABLE subcontractor_rule_store');
        $this->addSql('DROP TABLE subcontractor_rule');
        $this->addSql('DROP TABLE subcontractor');
    }
}
