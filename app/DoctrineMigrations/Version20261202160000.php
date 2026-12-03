<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A delivery form can now carry a custom message, written in Markdown and
 * shown above the form, for instructions the customer should read before
 * filling it in.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/5348
 */
final class Version20261202160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add delivery_form.banner_content';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE delivery_form ADD banner_content TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE delivery_form DROP banner_content');
    }
}
