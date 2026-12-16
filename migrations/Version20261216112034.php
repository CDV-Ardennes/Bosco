<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216112034 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the custom host of the associations, which the application never resolved';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_fd8521cccf2713fd');
        $this->addSql('ALTER TABLE association DROP host');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE association ADD host VARCHAR(253) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_fd8521cccf2713fd ON association (host)');
    }
}
