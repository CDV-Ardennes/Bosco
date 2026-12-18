<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218135333 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Users get their names and their last login from Coupée, and have no password';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user DROP password');
        $this->addSql('ALTER TABLE app_user ALTER first_name DROP NOT NULL');
        $this->addSql('ALTER TABLE app_user ALTER last_name DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Nothing reads the password since ADR 0034: an empty value is enough.
        $this->addSql("ALTER TABLE app_user ADD password VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql('ALTER TABLE app_user ALTER password DROP DEFAULT');
        $this->addSql('ALTER TABLE app_user DROP last_login_at');
        $this->addSql("UPDATE app_user SET first_name = '' WHERE first_name IS NULL");
        $this->addSql("UPDATE app_user SET last_name = '' WHERE last_name IS NULL");
        $this->addSql('ALTER TABLE app_user ALTER first_name SET NOT NULL');
        $this->addSql('ALTER TABLE app_user ALTER last_name SET NOT NULL');
    }
}
