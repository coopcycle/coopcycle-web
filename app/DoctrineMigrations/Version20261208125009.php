<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208125009 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Time tracking: duty sessions, validation of worked time';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE duty_session (id SERIAL NOT NULL, user_id INT NOT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ended_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_BD78D405A76ED395 ON duty_session (user_id)');
        $this->addSql('CREATE INDEX IDX_BD78D405A76ED395D46F4E3 ON duty_session (user_id, started_at)');
        $this->addSql('CREATE UNIQUE INDEX duty_session_open_user_uniq ON duty_session (user_id) WHERE (ended_at IS NULL)');
        $this->addSql('ALTER TABLE duty_session ADD CONSTRAINT FK_BD78D405A76ED395 FOREIGN KEY (user_id) REFERENCES api_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE shift_time_adjustment ADD validated_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE shift_time_adjustment ADD source VARCHAR(16) DEFAULT \'report\' NOT NULL');
        $this->addSql('ALTER TABLE shift_time_adjustment ADD validated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE shift_time_adjustment ADD CONSTRAINT FK_7BCF79C8C69DE5E5 FOREIGN KEY (validated_by_id) REFERENCES api_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_7BCF79C8C69DE5E5 ON shift_time_adjustment (validated_by_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE duty_session DROP CONSTRAINT FK_BD78D405A76ED395');
        $this->addSql('DROP TABLE duty_session');
        $this->addSql('ALTER TABLE shift_time_adjustment DROP CONSTRAINT FK_7BCF79C8C69DE5E5');
        $this->addSql('ALTER TABLE shift_time_adjustment DROP validated_by_id');
        $this->addSql('ALTER TABLE shift_time_adjustment DROP source');
        $this->addSql('ALTER TABLE shift_time_adjustment DROP validated_at');
    }
}
