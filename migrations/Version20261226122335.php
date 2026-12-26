<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226122335 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A super admin can deactivate an association';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE association ADD deactivated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE association DROP deactivated_at');
    }
}
