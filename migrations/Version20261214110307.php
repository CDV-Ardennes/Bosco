<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214110307 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the notification table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification (id UUID NOT NULL, title VARCHAR(100) NOT NULL, description VARCHAR(100) NOT NULL, parameters JSONB NOT NULL, action_route VARCHAR(100) NOT NULL, action_params JSONB NOT NULL, read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_BF5476CAEFB9C8A5 ON notification (association_id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification DROP CONSTRAINT FK_BF5476CAEFB9C8A5');
        $this->addSql('DROP TABLE notification');
    }
}
