<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210152353 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the association and app_user tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id UUID NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, role VARCHAR(32) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE INDEX IDX_88BDF3E9EFB9C8A5 ON app_user (association_id)');
        $this->addSql('CREATE TABLE association (id UUID NOT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(100) NOT NULL, rna VARCHAR(10) DEFAULT NULL, siret VARCHAR(14) DEFAULT NULL, host VARCHAR(253) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FD8521CC989D9B62 ON association (slug)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FD8521CC69FF72CB ON association (rna)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FD8521CC26E94372 ON association (siret)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FD8521CCCF2713FD ON association (host)');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9EFB9C8A5');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE association');
    }
}
