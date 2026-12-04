<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Turns the embedded delivery form into a multi-step form flow, and drops the
 * "choose a vehicle" option it used to offer.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/4859
 * @see https://github.com/coopcycle/coopcycle-web/issues/4865
 */
final class Version20261203092251 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add flow state to delivery form submissions, drop DeliveryForm.withVehicle';
    }

    public function up(Schema $schema): void
    {
        // A submission is now created as soon as the first step of the flow
        // validates, and holds the flow's state until the wizard is finished;
        // the price is only known once it is.
        $this->addSql('ALTER TABLE delivery_form_submission ADD flow_data TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE delivery_form_submission ALTER price DROP NOT NULL');

        $this->addSql('ALTER TABLE delivery_form DROP with_vehicle');
    }

    public function down(Schema $schema): void
    {
        // Submissions of wizards that were never finished have no price, and
        // nothing sensible to put in it; drop them.
        $this->addSql('DELETE FROM delivery_form_submission WHERE price IS NULL');

        $this->addSql('ALTER TABLE delivery_form_submission DROP flow_data');
        $this->addSql('ALTER TABLE delivery_form_submission ALTER price SET NOT NULL');

        $this->addSql('ALTER TABLE delivery_form ADD with_vehicle BOOLEAN DEFAULT FALSE NOT NULL');
    }
}
