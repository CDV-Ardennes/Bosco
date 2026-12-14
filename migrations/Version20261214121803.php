<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214121803 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the personal_access_token table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE personal_access_token (id UUID NOT NULL, label VARCHAR(100) NOT NULL, token_hash CHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5017171AB3BC57DA ON personal_access_token (token_hash)');
        $this->addSql('CREATE INDEX IDX_5017171AEFB9C8A5 ON personal_access_token (association_id)');
        $this->addSql('CREATE INDEX IDX_5017171AA76ED395 ON personal_access_token (user_id)');
        $this->addSql('ALTER TABLE personal_access_token ADD CONSTRAINT FK_5017171AEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE personal_access_token ADD CONSTRAINT FK_5017171AA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE personal_access_token DROP CONSTRAINT FK_5017171AEFB9C8A5');
        $this->addSql('ALTER TABLE personal_access_token DROP CONSTRAINT FK_5017171AA76ED395');
        $this->addSql('DROP TABLE personal_access_token');
    }
}
